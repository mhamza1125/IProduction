<?php

namespace App\Support\Monitoring;

/** One line of the system health screen (P18). */
final class HealthCheck
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const FAILED = 'failed';

    public const INFO = 'info';

    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $status,
        public readonly string $value,
        public readonly ?string $detail = null,
    ) {}

    /** @return array{key: string, label: string, status: string, value: string, detail: string|null} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'status' => $this->status, 'value' => $this->value, 'detail' => $this->detail];
    }
}
