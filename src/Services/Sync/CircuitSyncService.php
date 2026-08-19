<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Sync;

use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;
use LibreNMS\Plugins\NetBoxContext\Services\Api\NetBoxApiClient;
use LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers\CircuitNormalizer;

class CircuitSyncService extends AbstractCacheSync
{
    protected function type(): SyncType
    {
        return SyncType::Circuits;
    }

    protected function endpoint(): string
    {
        return NetBoxApiClient::ENDPOINT_CIRCUITS;
    }

    protected function table(): string
    {
        return 'netbox_context_circuits';
    }

    protected function keyColumn(): string
    {
        return 'netbox_circuit_id';
    }

    /** @return array<string, mixed> */
    protected function query(): array
    {
        return [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $page
     * @return array<int, array<string, mixed>>
     */
    protected function normalizePage(array $page): array
    {
        $normalizer = new CircuitNormalizer($this->baseUrlOrNull());
        $rows = [];

        foreach ($page as $payload) {
            $dto = $normalizer->normalize($payload);
            if ($dto === null) {
                continue;
            }

            $rows[] = $dto->toRow() + ['source_hash' => $dto->sourceHash()];
        }

        return $rows;
    }

    private function baseUrlOrNull(): ?string
    {
        try {
            return $this->client->baseUrl();
        } catch (\Throwable) {
            return null;
        }
    }
}
