<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

final readonly class NetBoxCircuitDto
{
    /** @param  array<int, array<string, mixed>>  $terminations */
    public function __construct(
        public int $netboxCircuitId,
        public ?string $cid,
        public ?string $provider,
        public ?string $circuitType,
        public ?string $status,
        public ?string $tenantName,
        public ?int $commitRate,
        public ?string $description,
        public array $terminations = [],
        public ?string $netboxUrl = null,
        public ?string $netboxLastUpdatedAt = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'netbox_circuit_id' => $this->netboxCircuitId,
            'cid' => $this->cid,
            'provider' => $this->provider,
            'circuit_type' => $this->circuitType,
            'status' => $this->status,
            'tenant_name' => $this->tenantName,
            'commit_rate' => $this->commitRate,
            'description' => $this->description,
            'terminations_json' => json_encode($this->terminations),
            'netbox_url' => $this->netboxUrl,
            'netbox_last_updated_at' => $this->netboxLastUpdatedAt,
        ];
    }

    public function sourceHash(): string
    {
        return hash('sha256', (string) json_encode($this->toRow()));
    }
}
