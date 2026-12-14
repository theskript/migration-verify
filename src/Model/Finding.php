<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Model;

final readonly class Finding
{
    public const ERROR = 'error';
    public const WARNING = 'warning';

    public function __construct(
        public string $code,
        public string $severity,
        public string $where,
        public string $message,
    ) {
    }

    /** @return array{code: string, severity: string, where: string, message: string} */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'severity' => $this->severity,
            'where' => $this->where,
            'message' => $this->message,
        ];
    }
}
