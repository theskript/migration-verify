<?php

declare(strict_types=1);

namespace Alder\MigrationVerify;

final class Text
{
    public static function plural(int $n, string $word): string
    {
        return $n . ' ' . $word . ($n === 1 ? '' : 's');
    }
}
