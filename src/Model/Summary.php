<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Model;

final readonly class Summary
{
    /** @param array<string, int> $byCode */
    public function __construct(
        public int $sourcePages,
        public int $destinationPages,
        public int $redirects,
        public int $errors,
        public int $warnings,
        public array $byCode,
    ) {
    }

    /**
     * @param list<Redirect> $redirects
     * @param list<Finding>  $findings
     */
    public static function of(Site $source, Site $destination, array $redirects, array $findings): self
    {
        $byCode = [];
        $errors = 0;
        $warnings = 0;
        foreach ($findings as $finding) {
            $byCode[$finding->code] = ($byCode[$finding->code] ?? 0) + 1;
            if ($finding->severity === Finding::ERROR) {
                $errors++;
            } elseif ($finding->severity === Finding::WARNING) {
                $warnings++;
            }
        }
        ksort($byCode, SORT_STRING);

        return new self(
            count($source->pages),
            count($destination->pages),
            count($redirects),
            $errors,
            $warnings,
            $byCode,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'sourcePages' => $this->sourcePages,
            'destinationPages' => $this->destinationPages,
            'redirects' => $this->redirects,
            'errors' => $this->errors,
            'warnings' => $this->warnings,
            'byCode' => $this->byCode === [] ? new \stdClass() : $this->byCode,
        ];
    }
}
