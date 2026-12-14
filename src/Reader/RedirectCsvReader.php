<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Reader;

use Alder\MigrationVerify\InputError;
use Alder\MigrationVerify\Model\Redirect;

final class RedirectCsvReader
{
    /** @return list<Redirect> */
    public static function fromFile(string $path, string $label = 'redirects'): array
    {
        return self::parse(Files::read($path, $label), $label);
    }

    /** @return list<Redirect> */
    public static function parse(string $text, string $label = 'redirects'): array
    {
        try {
            $rows = self::parseCsv($text);
        } catch (InputError $error) {
            throw new InputError($label . ': ' . $error->getMessage(), 0, $error);
        }
        if ($rows === []) {
            throw new InputError($label . ': file is empty; expected the header old,new,status');
        }
        $header = implode(',', array_map(static fn (string $cell): string => strtolower(trim($cell)), $rows[0]));
        if ($header !== 'old,new,status') {
            throw new InputError(sprintf('%s: header must be old,new,status (found %s)', $label, $header));
        }

        $redirects = [];
        foreach (array_slice($rows, 1) as $index => $cells) {
            $number = $index + 1;
            if (count($cells) !== 3) {
                throw new InputError(sprintf('%s: row %d has %d columns, expected 3', $label, $number, count($cells)));
            }
            [$old, $new, $status] = array_map('trim', $cells);
            if ($old === '' || $new === '') {
                throw new InputError(sprintf('%s: row %d has an empty old or new url', $label, $number));
            }
            $redirects[] = new Redirect($old, $new, $status);
        }

        return $redirects;
    }

    /** @return list<list<string>> */
    public static function parseCsv(string $text): array
    {
        $src = str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
        $length = strlen($src);
        $rows = [];
        $row = [];
        $field = '';
        $inQuotes = false;
        for ($i = 0; $i < $length; $i++) {
            $c = $src[$i];
            if ($inQuotes) {
                if ($c === '"') {
                    if (($src[$i + 1] ?? '') === '"') {
                        $field .= '"';
                        $i++;
                    } else {
                        $inQuotes = false;
                    }
                } else {
                    $field .= $c;
                }
            } elseif ($c === '"' && $field === '') {
                $inQuotes = true;
            } elseif ($c === ',') {
                $row[] = $field;
                $field = '';
            } elseif ($c === "\n" || $c === "\r") {
                if ($c === "\r" && ($src[$i + 1] ?? '') === "\n") {
                    $i++;
                }
                $row[] = $field;
                $rows[] = $row;
                $row = [];
                $field = '';
            } else {
                $field .= $c;
            }
        }
        if ($inQuotes) {
            throw new InputError('unterminated quoted field');
        }
        if ($field !== '' || $row !== []) {
            $row[] = $field;
            $rows[] = $row;
        }

        return array_values(array_filter(
            $rows,
            static fn (array $r): bool => !(count($r) === 1 && trim($r[0]) === ''),
        ));
    }
}
