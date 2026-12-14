<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Model;

final readonly class Media
{
    public function __construct(public string $path)
    {
    }
}
