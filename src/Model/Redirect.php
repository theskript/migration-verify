<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Model;

final readonly class Redirect
{
    public function __construct(public string $old, public string $new, public string $status = '301')
    {
    }
}
