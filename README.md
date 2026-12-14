# migration-verify

A post-migration check for a website that moved from WordPress to Drupal. It reads an export of the source site in a simplified version of WordPress's WXR (WordPress eXtended RSS) format, an export of the destination site in a simplified version of Drupal's JSON:API shape, and a redirect map as CSV. It fails when the migration lost or damaged something: a page that is gone, text that changed, a redirect that is missing or loops, a link that no longer resolves, an image that did not arrive. Plain PHP, no framework, no network code.

This is a demonstration. Every page, URL, file name and figure in `sample/` is invented (a small community garden club called Alder Garden Club). There is no client or employer material in this repository.

## The problem

After a migration the new site usually looks right on the pages someone opens, and the damage is found weeks later: an old URL that returns a 404, a redirect that points at another redirect, a paragraph that lost a sentence, a page that is listed twice. Checking this by hand does not scale past a few dozen pages, and a crawl of the live site cannot tell what was supposed to be there. Comparing the two exports can.

## Design

- **The readers know the formats, the checks do not.** `WxrReader` and `DrupalJsonApiReader` turn each export into the same neutral model (`Page`: id, url, title, body, images; plus a media list). Every check runs on that model, so a check is written once and the differences between WordPress and Drupal stay in two small classes.
- **Matching.** A source page matches a destination page by id first (the WordPress post ID against the Drupal node ID, which the sample assumes the migration carried over), then by URL, then through its redirect.
- **Normalisation.** URLs are compared without a trailing slash, query or fragment, and without regard to case. Text is compared after tags are removed (block tags such as `p`, `li` and `div` separate words), the entities `&amp;`, `&lt;`, `&gt;`, `&quot;`, `&apos;`, `&#39;` and `&nbsp;` are decoded once, whitespace is collapsed and case is folded. Markup and spacing changes do not count as content changes.
- **Safe parsing.** The WXR file is parsed with libxml with network access off and external entities not loaded; a file that declares a `DOCTYPE` or entities is rejected. XML and JSON errors become one-line input errors, not stack traces.
- **Deterministic output.** Findings are sorted by severity, then code, then location, then message, so the same inputs always give the same report.

## Input

Both formats are simplified versions of the public ones. Only the parts listed here are read; anything else in the file is ignored.

**Source, WXR** (`rss > channel > item`, with the usual `wp`, `content`, `excerpt` and `dc` namespaces declared):

- Items with `wp:post_type` of `post` or `page` and `wp:status` of `publish` become pages. Other types and other statuses are skipped.
- `wp:post_id` is the id. `link` gives the URL (only its path is kept); when `link` is empty the URL is built from `wp:post_name`. `title` is the title. `content:encoded` (HTML, usually in CDATA) is the body. `wp:post_date` is read and ignored by the checks.
- Items with `wp:post_type` of `attachment` form the media list, from `wp:attachment_url` (path only).
- Images used by a page are the `<img src>` values in its content.

**Destination, Drupal JSON:API** (a document with a `data` array and an optional `included` array):

- Resources of type `node--article` or `node--page` with `attributes.status` true become pages. Unpublished nodes are skipped. A published node needs `attributes.drupal_internal__nid`, `attributes.title` and `attributes.path.alias`.
- `attributes.drupal_internal__nid` is the id, `attributes.path.alias` the URL, `attributes.body.value` the body (a null or missing body is empty).
- `relationships.field_image.data` (a list of `{type, id}`, or a single object) is resolved against the `file--file` resources in `included`; the page image is that file's `attributes.uri.url`. A reference to a file that is not in `included` is kept as `unresolved:<id>`, so `image_missing` reports it.
- The media list is every `file--file` in `included` that has an `attributes.uri.url`.
- Pagination (`links.next`) is not followed.

**Redirects, CSV** with the header `old,new,status`; quoted fields and CRLF line ends are handled.

```
old,new,status
/about/membership/,/join,301
```

The images and media of the source are read but not compared: the checks look at what arrived on the destination.

## The checks

Each check is a pure function in `src/Checks.php` that returns findings with a code, a severity, a location and a message.

| Code | Severity | Reports |
| --- | --- | --- |
| `missing_page` | error | A source page with no destination page and no redirect to an existing destination page. |
| `content_changed` | error | The title or body text differs after normalisation. The message gives the first differing word and the word counts, never the body. |
| `redirect_missing` | error | A source page whose destination URL differs from its source URL, with no row in the redirect map. |
| `redirect_target_missing` | error | A redirect whose target is neither a destination page nor itself an old URL. |
| `redirect_chain` | warning | A redirect whose target redirects again. |
| `redirect_loop` | error | A redirect that leads back to a URL it already passed through. |
| `redirect_status` | warning or error | Status 302 is a warning; any status other than 301, 302 or 308 is an error. |
| `broken_internal_link` | error | A link in a destination body that starts with `/` and matches no destination page, redirect or media file. |
| `image_missing` | error | A destination page lists an image path that is not in the destination media list. |
| `orphan_page` | warning | A destination page that no source page maps to. |
| `duplicate_url` | error | Two or more destination pages with the same normalised URL. |

A summary line with counts is printed after the findings.

## Command line

```sh
php bin/migration-verify --source source.xml --destination destination.json --redirects redirects.csv [--json] [--fail-on-warning]
```

- `--json` prints `{ "result", "summary", "findings" }` instead of text.
- `--fail-on-warning` makes warnings fail the run.

Try it on the sample data:

```sh
php bin/migration-verify --source sample/source.xml --destination sample/destination.json --redirects sample/redirects.csv
php bin/migration-verify --source sample/source.xml --destination sample/destination-broken.json --redirects sample/redirects-broken.csv
```

### Exit codes

| Code | Meaning |
| --- | --- |
| 0 | No errors. Warnings may be listed. |
| 1 | At least one error, or at least one warning with `--fail-on-warning`. |
| 2 | Usage or input problem: unknown or missing option, unreadable file, malformed XML or JSON, a `DOCTYPE` in the XML, a node with a missing required attribute, or a redirects file with the wrong header or row shape. The reason is one line on stderr. |

## Sample output

The second command above (the deliberately broken destination), abridged; the full run prints 14 findings, and the summary line counts all of them:

```
ERROR broken_internal_link /home - link /events has no destination page, redirect or media file
ERROR content_changed /news/spring-plant-sale/ - body differs at word 6 (source 26 words, destination 26 words)
ERROR duplicate_url /join - 2 destination pages share this url (ids 13, 41)
ERROR image_missing /projects/community-beds - image unresolved:0b6f4d52-7e1a-4c93-a2d8-5f3e9c7b1a64 is not in destination media
ERROR missing_page /events/ - source page has no destination page and no redirect to one
ERROR redirect_loop /advice/ - loop: /advice/ -> /tips/ -> /advice/
...
WARNING orphan_page /JOIN - no source page maps to this destination page (id 41)
WARNING redirect_chain /old-plots/ - chain of 2 redirects: /old-plots/ -> /plots/ -> /projects/community-beds
...
migration-verify: FAIL (10 errors, 4 warnings; 8 source pages, 9 destination pages, 8 redirects)
```

The first command prints only `migration-verify: PASS (0 errors, 0 warnings; 8 source pages, 8 destination pages, 3 redirects)`. The clean sample has no warnings.

## Run

The tool needs PHP 8.3 or later with the `dom`, `json`, `libxml` and `mbstring` extensions. The tests use PHPUnit 13, which needs PHP 8.4.1 or later; CI runs them on PHP 8.4.

```sh
composer install
composer test
```

For the number of tests, see the test output. They use small inline fixtures, and the command line is run as a child process against the files in `sample/`. They check:

- Each reader: a valid file, namespaces, CDATA, skipped statuses and types, attachments, `<img>` extraction, included-file resolution, missing attributes, malformed or hostile input (a `DOCTYPE`, entities, invalid JSON) and quoted CSV fields.
- Each check has a case that passes, a case that fails, and an edge case: trailing slash, entities, upper case, empty body, a redirect loop of two, a chain of three.
- The report text and JSON are the same for the same findings in any order.
- Exit codes 0, 1 and 2, the `--json` counts, and `--fail-on-warning` turning a warning-only run from exit 0 into exit 1.
- Every file in `sample/` parses, the clean sample has no findings, the broken sample produces the documented codes, and the README names every check code.

## What this does not show

- No live WordPress or Drupal instance and no real export. The input is a simplified shape written for this demonstration; it does not claim to cover every plugin, custom field, multisite setup or media variant.
- No crawl of rendered pages. Only the exported fields are compared, so a template or theme problem is not seen.
- No visual diff.
- No search ranking or SEO analysis.
- No taxonomy, user or comment migration, and no custom fields.
- Links are read only from `href` attributes in page bodies, and only links that start with `/` are checked. Links in menus, templates or scripts are not seen.
- Content comparison is text only. Changes to markup, attributes, image alt text or embedded media are not reported.
- Media files are compared by path only, not by size or content.
- Matching relies on a stable id, a URL or a redirect; a page that changed all three is reported as missing.
- Large exports were not tested. Both exports and the redirect list are read into memory.
- It is not a migration tool: it only verifies.

## Licence

MIT. See `LICENSE`.
