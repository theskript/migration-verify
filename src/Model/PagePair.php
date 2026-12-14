<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Model;

final readonly class PagePair
{
    public function __construct(public Page $source, public ?Page $destination)
    {
    }
}
