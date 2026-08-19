<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Sync;

use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;
use LibreNMS\Plugins\NetBoxContext\Services\Api\NetBoxApiClient;
use LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers\DeviceNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;

class DeviceSyncService extends AbstractCacheSync
{
    public function __construct(NetBoxApiClient $client, SettingStore $settings)
    {
        parent::__construct($client, $settings);
    }

    protected function type(): SyncType
    {
        return SyncType::Devices;
    }

    protected function endpoint(): string
    {
        return NetBoxApiClient::ENDPOINT_DEVICES;
    }

    protected function table(): string
    {
        return 'netbox_context_devices';
    }

    protected function keyColumn(): string
    {
        return 'netbox_device_id';
    }

    /** @return array<string, mixed> */
    protected function query(): array
    {
        // Operator-supplied NetBox-side filters, e.g. limiting the sync to a
        // few sites on a shared NetBox.
        return $this->settings->array('sync.device_filters');
    }

    /**
     * @param  array<int, array<string, mixed>>  $page
     * @return array<int, array<string, mixed>>
     */
    protected function normalizePage(array $page): array
    {
        $normalizer = new DeviceNormalizer($this->baseUrlOrNull());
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
