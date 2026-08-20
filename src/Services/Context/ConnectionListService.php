<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Context;

use LibreNMS\Plugins\NetBoxContext\DTO\ConnectionContext;
use LibreNMS\Plugins\NetBoxContext\DTO\ConnectionList;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxDevice;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxInterface;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Support\NetBoxUrl;
use Throwable;

/**
 * Every documented cable leaving one device.
 *
 * The adjacency is already in the cache: InterfaceSyncService stores the far
 * end of each cable in `connection_json`, so this is a read of local tables
 * and never a NetBox call, exactly like the two context services.
 *
 * Query count is fixed at three regardless of how many ports the device has —
 * the interfaces, then one batched lookup each for the far-end NetBox devices
 * and their LibreNMS mappings. Resolving those per row would put an N+1 on the
 * device overview page, which is the one page in LibreNMS that must stay fast.
 */
class ConnectionListService
{
    /** Fallback cap, used when the setting is missing or nonsensical. */
    private const DEFAULT_MAX = 100;

    public function __construct(private readonly SettingStore $settings)
    {
    }

    public function forNetBoxDevice(int $netboxDeviceId): ConnectionList
    {
        if (! $this->settings->bool('display.connections', true)) {
            return ConnectionList::empty();
        }

        $rows = $this->documentedConnections($netboxDeviceId);
        $total = count($rows);

        if ($total === 0) {
            return ConnectionList::empty();
        }

        $max = $this->maxConnections();
        $visible = array_slice($rows, 0, $max);

        return new ConnectionList(
            connections: $this->hydrate($visible),
            total: $total,
            truncated: $total > $max,
        );
    }

    /**
     * The device's cabled interfaces, in natural interface order.
     *
     * The "is there a cable?" test happens in PHP, not in SQL. An interface
     * with no cable is stored as the JSON literal `null` rather than as SQL
     * NULL, so `whereNotNull` does not filter it out, and expressing the test
     * as a JSON path predicate would differ between MySQL and SQLite for no
     * gain — the column is not indexable either way. Only the columns used are
     * selected, which is what actually keeps this cheap on a chassis switch.
     *
     * @return array<int, array{name: string, interface: NetBoxInterface, data: array<string, mixed>}>
     */
    private function documentedConnections(int $netboxDeviceId): array
    {
        $interfaces = NetBoxInterface::query()
            ->where('netbox_device_id', $netboxDeviceId)
            ->get(['id', 'netbox_interface_id', 'netbox_device_id', 'name', 'connection_json', 'netbox_url']);

        $rows = [];
        foreach ($interfaces as $interface) {
            $data = $interface->connection_json;

            if (! is_array($data) || ($data['documented'] ?? false) !== true) {
                continue;
            }

            $rows[] = [
                'name' => (string) $interface->name,
                'interface' => $interface,
                'data' => $data,
            ];
        }

        // Te1/1/2 belongs before Te1/1/10; a plain sort puts it after.
        usort($rows, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * Turn the visible rows into view-ready DTOs.
     *
     * @param  array<int, array{name: string, interface: NetBoxInterface, data: array<string, mixed>}>  $rows
     * @return array<int, ConnectionContext>
     */
    private function hydrate(array $rows): array
    {
        $remoteIds = [];
        foreach ($rows as $row) {
            $id = $row['data']['remote_device_id'] ?? null;
            if (is_int($id)) {
                $remoteIds[$id] = true;
            }
        }

        $remoteIds = array_keys($remoteIds);
        $devices = $this->remoteDevices($remoteIds);
        $librenms = $this->librenmsDeviceIds($remoteIds);
        $base = $this->baseUrl();

        $connections = [];
        foreach ($rows as $row) {
            $connections[] = $this->connection($row['interface'], $row['data'], $devices, $librenms, $base);
        }

        return $connections;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, NetBoxDevice>  $devices
     * @param  array<int, int>  $librenms
     */
    private function connection(
        NetBoxInterface $interface,
        array $data,
        array $devices,
        array $librenms,
        ?string $base,
    ): ConnectionContext {
        $cable = is_array($data['cable'] ?? null) ? $data['cable'] : [];
        $remoteId = is_int($data['remote_device_id'] ?? null) ? $data['remote_device_id'] : null;
        $remote = $remoteId === null ? null : ($devices[$remoteId] ?? null);

        return new ConnectionContext(
            documented: true,
            terminationType: $this->stringOrNull($data['termination_type'] ?? null),
            terminationTypeLabel: $this->stringOrNull($data['termination_type_label'] ?? null),
            // The name on the payload is what the cable actually points at;
            // the cached device is only a fallback and an enrichment source.
            remoteDevice: $this->stringOrNull($data['remote_device'] ?? null) ?? $remote?->name,
            remoteInterface: $this->stringOrNull($data['remote_interface'] ?? null),
            remoteSite: $remote?->site_name,
            remoteLocation: $remote?->location_name,
            remoteDeviceUrl: $remote?->netbox_url,
            cableLabel: $this->stringOrNull($cable['label'] ?? null),
            cableStatus: $this->stringOrNull($cable['status'] ?? null),
            cableType: $this->stringOrNull($cable['type'] ?? null),
            cableUrl: NetBoxUrl::objectUrl($base, 'dcim/cables', $cable['id'] ?? null),
            endpointDescription: $this->stringOrNull($data['endpoint_description'] ?? null),
            localInterfaceName: $interface->name,
            localInterfaceUrl: $interface->netbox_url,
            remoteLibrenmsDeviceId: $remoteId === null ? null : ($librenms[$remoteId] ?? null),
            traced: ($data['traced'] ?? false) === true,
        );
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, NetBoxDevice>
     */
    private function remoteDevices(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $devices = NetBoxDevice::query()
            ->whereIn('netbox_device_id', $ids)
            ->get(['netbox_device_id', 'name', 'site_name', 'location_name', 'netbox_url']);

        $keyed = [];
        foreach ($devices as $device) {
            $keyed[$device->netbox_device_id] = $device;
        }

        return $keyed;
    }

    /**
     * NetBox device id => LibreNMS device id, for the far ends this LibreNMS
     * also monitors. Only resolved mappings count: an ambiguous match must not
     * become a confident link to one of its candidates.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function librenmsDeviceIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $mappings = DeviceMapping::query()
            ->whereIn('netbox_device_id', $ids)
            ->get(['device_id', 'netbox_device_id', 'state']);

        $resolved = [];
        foreach ($mappings as $mapping) {
            if ($mapping->netbox_device_id === null || ! $mapping->state()->isResolved()) {
                continue;
            }

            $resolved[$mapping->netbox_device_id] = (int) $mapping->device_id;
        }

        return $resolved;
    }

    private function maxConnections(): int
    {
        $max = $this->settings->int('display.max_connections', self::DEFAULT_MAX);

        return $max > 0 ? $max : self::DEFAULT_MAX;
    }

    private function baseUrl(): ?string
    {
        try {
            return NetBoxUrl::normalizeBase($this->settings->string('connection.url'));
        } catch (Throwable) {
            return null;
        }
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
