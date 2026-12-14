<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Reader;

use Alder\MigrationVerify\InputError;

final class Files
{
    public static function read(string $path, string $label): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InputError(sprintf('%s: cannot read %s', $label, $path));
        }
        $text = file_get_contents($path);
        if ($text === false) {
            throw new InputError(sprintf('%s: cannot read %s', $label, $path));
        }

        return $text;
    }
}
