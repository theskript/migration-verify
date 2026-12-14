<?php

declare(strict_types=1);

namespace Alder\MigrationVerify;

use Alder\MigrationVerify\Model\Summary;
use Alder\MigrationVerify\Reader\DrupalJsonApiReader;
use Alder\MigrationVerify\Reader\RedirectCsvReader;
use Alder\MigrationVerify\Reader\WxrReader;

final class Cli
{
    private const VALUE_OPTIONS = ['source', 'destination', 'redirects'];

    /**
     * @param list<string> $args
     *
     * @return array{0: int, 1: string, 2: string} exit code, stdout, stderr
     */
    public static function run(array $args): array
    {
        try {
            $options = self::parseArgs($args);
            $source = WxrReader::fromFile($options['source'], 'source');
            $destination = DrupalJsonApiReader::fromFile($options['destination'], 'destination');
            $redirects = RedirectCsvReader::fromFile($options['redirects'], 'redirects');

            $findings = Report::sort(Checks::all($source, $destination, $redirects));
            $summary = Summary::of($source, $destination, $redirects, $findings);
            $failOnWarning = $options['failOnWarning'];
            $output = $options['json']
                ? Report::formatJson($findings, $summary, $failOnWarning)
                : Report::formatText($findings, $summary, $failOnWarning);

            return [Report::exitCode($summary, $failOnWarning), $output, ''];
        } catch (InputError $error) {
            $message = preg_replace('/\s*\n\s*/', ' ', $error->getMessage());

            return [2, '', 'migration-verify: ' . $message . "\n"];
        }
    }

    /**
     * @param list<string> $args
     *
     * @return array{source: string, destination: string, redirects: string, json: bool, failOnWarning: bool}
     */
    private static function parseArgs(array $args): array
    {
        $values = [];
        $json = false;
        $failOnWarning = false;
        for ($i = 0, $count = count($args); $i < $count; $i++) {
            $arg = $args[$i];
            if (in_array(substr($arg, 2), self::VALUE_OPTIONS, true) && str_starts_with($arg, '--')) {
                $value = $args[$i + 1] ?? null;
                if ($value === null || str_starts_with($value, '--')) {
                    throw new InputError($arg . ' needs a file path');
                }
                $values[substr($arg, 2)] = $value;
                $i++;
            } elseif ($arg === '--json') {
                $json = true;
            } elseif ($arg === '--fail-on-warning') {
                $failOnWarning = true;
            } else {
                throw new InputError('unknown argument ' . $arg);
            }
        }
        foreach (self::VALUE_OPTIONS as $name) {
            if (!isset($values[$name]) || $values[$name] === '') {
                throw new InputError('missing --' . $name);
            }
        }

        return [
            'source' => $values['source'],
            'destination' => $values['destination'],
            'redirects' => $values['redirects'],
            'json' => $json,
            'failOnWarning' => $failOnWarning,
        ];
    }
}
