<?php

declare(strict_types=1);

namespace Alder\MigrationVerify;

use Alder\MigrationVerify\Model\Finding;
use Alder\MigrationVerify\Model\Summary;

final class Report
{
    /**
     * @param list<Finding> $findings
     *
     * @return list<Finding>
     */
    public static function sort(array $findings): array
    {
        usort(
            $findings,
            static fn (Finding $a, Finding $b): int => self::rank($a->severity) <=> self::rank($b->severity)
                ?: strcmp($a->code, $b->code)
                ?: strcmp($a->where, $b->where)
                ?: strcmp($a->message, $b->message),
        );

        return $findings;
    }

    public static function exitCode(Summary $summary, bool $failOnWarning = false): int
    {
        if ($summary->errors > 0) {
            return 1;
        }

        return $failOnWarning && $summary->warnings > 0 ? 1 : 0;
    }

    /** @param list<Finding> $findings */
    public static function formatText(array $findings, Summary $summary, bool $failOnWarning = false): string
    {
        $lines = [];
        foreach (self::sort($findings) as $finding) {
            $lines[] = sprintf('%s %s %s - %s', strtoupper($finding->severity), $finding->code, $finding->where, $finding->message);
        }
        $lines[] = sprintf(
            'migration-verify: %s (%s, %s; %s, %s, %s)',
            self::exitCode($summary, $failOnWarning) === 0 ? 'PASS' : 'FAIL',
            Text::plural($summary->errors, 'error'),
            Text::plural($summary->warnings, 'warning'),
            Text::plural($summary->sourcePages, 'source page'),
            Text::plural($summary->destinationPages, 'destination page'),
            Text::plural($summary->redirects, 'redirect'),
        );

        return implode("\n", $lines) . "\n";
    }

    /** @param list<Finding> $findings */
    public static function formatJson(array $findings, Summary $summary, bool $failOnWarning = false): string
    {
        $document = [
            'result' => self::exitCode($summary, $failOnWarning) === 0 ? 'pass' : 'fail',
            'summary' => $summary->toArray(),
            'findings' => array_map(static fn (Finding $f): array => $f->toArray(), self::sort($findings)),
        ];

        return json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }

    private static function rank(string $severity): int
    {
        return match ($severity) {
            Finding::ERROR => 0,
            Finding::WARNING => 1,
            default => 2,
        };
    }
}
