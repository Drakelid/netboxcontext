<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Sync;

use Illuminate\Support\Facades\DB;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;
use LibreNMS\Plugins\NetBoxContext\Services\Api\NetBoxApiClient;
use LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers\ConnectionNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers\FieldReader;
use LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers\InterfaceNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\InterfaceNameNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;

/**
 * Interface cache synchronisation, including cabling and the addresses
 * assigned to each interface.
 *
 * Cable and path endpoints ride along on the interface payload, so connection
 * data costs no extra requests. IP addresses do not — NetBox exposes them from
 * the IPAM side — so they are fetched as a second paged pass and are switchable
 * for installations that do not want the extra traffic.
 */
class InterfaceSyncService extends AbstractCacheSync
{
    public function __construct(
        NetBoxApiClient $client,
        SettingStore $settings,
        private readonly InterfaceNameNormalizer $names,
    ) {
        parent::__construct($client, $settings);
    }

    protected function type(): SyncType
    {
        return SyncType::Interfaces;
    }

    protected function endpoint(): string
    {
        return NetBoxApiClient::ENDPOINT_INTERFACES;
    }

    protected function table(): string
    {
        return 'netbox_context_interfaces';
    }

    protected function keyColumn(): string
    {
        return 'netbox_interface_id';
    }

    /** @return array<string, mixed> */
    protected function query(): array
    {
        return $this->settings->array('sync.interface_filters');
    }

    /**
     * @param  array<int, array<string, mixed>>  $page
     * @return array<int, array<string, mixed>>
     */
    protected function normalizePage(array $page): array
    {
        $normalizer = new InterfaceNormalizer(
            $this->names,
            new ConnectionNormalizer,
            $this->baseUrlOrNull(),
        );

        $rows = [];

        foreach ($page as $payload) {
            $dto = $normalizer->normalize($payload);
            if ($dto === null) {
                continue;
            }

            $row = $dto->toRow();
            // Addresses come from the second pass. Dropping the column from
            // the write keeps this pass from blanking them; the DTO always
            // carries an empty list, so the hash is unaffected either way.
            unset($row['ip_addresses_json']);
            $rows[] = $row + ['source_hash' => $dto->sourceHash()];
        }

        return $rows;
    }

    protected function traverse(SyncReport $report): void
    {
        parent::traverse($report);

        if ($this->settings->bool('sync.enable_ip_addresses', true)) {
            $this->syncIpAddresses($report);
        }
    }

    /**
     * Attach IP addresses to the interfaces that carry them.
     *
     * The address list is built in memory first — an ISP-sized NetBox holds
     * far fewer addresses than interfaces, so this stays small — and then
     * written only to the interfaces whose stored list actually differs.
     */
    private function syncIpAddresses(SyncReport $report): void
    {
        /** @var array<int, array<int, array<string, mixed>>> $byInterface */
        $byInterface = [];

        foreach ($this->client->paginate(NetBoxApiClient::ENDPOINT_IP_ADDRESSES, [
            'assigned_object_type' => 'dcim.interface',
        ]) as $page) {
            $report->pages++;

            foreach ($page as $payload) {
                if (! is_array($payload)) {
                    continue;
                }

                $interfaceId = FieldReader::int($payload, 'assigned_object_id');
                $address = FieldReader::string($payload, 'address');

                if ($interfaceId === null || $address === null) {
                    continue;
                }

                $byInterface[$interfaceId][] = [
                    'address' => $address,
                    'status' => FieldReader::choice($payload, 'status'),
                    'role' => FieldReader::choice($payload, 'role'),
                ];
            }
        }

        $this->applyIpAddresses($byInterface);
    }

    /** @param  array<int, array<int, array<string, mixed>>>  $byInterface */
    private function applyIpAddresses(array $byInterface): void
    {
        $chunkSize = max(50, $this->settings->int('sync.chunk_size', 500));

        DB::table($this->table())
            ->select(['netbox_interface_id', 'ip_addresses_json'])
            ->orderBy('netbox_interface_id')
            ->chunk($chunkSize, function ($rows) use ($byInterface): void {
                foreach ($rows as $row) {
                    $id = (int) $row->netbox_interface_id;
                    $encoded = json_encode($byInterface[$id] ?? []);

                    if (($row->ip_addresses_json ?? null) === $encoded) {
                        continue;
                    }

                    DB::table($this->table())
                        ->where('netbox_interface_id', $id)
                        ->update(['ip_addresses_json' => $encoded]);
                }
            });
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
