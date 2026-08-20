<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Topology;

use App\Models\Device;
use App\Models\Port;
use Illuminate\Support\Facades\Schema;
use LibreNMS\Plugins\NetBoxContext\DTO\TopologyDrift;
use LibreNMS\Plugins\NetBoxContext\DTO\TopologyDriftReport;
use LibreNMS\Plugins\NetBoxContext\Enums\DriftState;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\DiscoveredLink;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxInterface;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\InterfaceNameNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Support\Hostname;

/**
 * NetBox's documented cabling against LibreNMS's discovered neighbours.
 *
 * This is the plugin's thesis applied to topology: NetBox holds the intent,
 * LibreNMS holds the observation, and the useful output is the list of places
 * they disagree. It reads only local tables — the NetBox side from the
 * interface cache, the LibreNMS side from `links`, which discovery maintains.
 *
 * Two rules keep the output trustworthy:
 *
 *  - **Every finding is anchored to a LibreNMS port with a resolved NetBox
 *    interface mapping.** Without that anchor there is no honest way to say
 *    "NetBox has no cable here", only "we do not know which NetBox interface
 *    this is" — a mapping problem the plugin already reports elsewhere, not
 *    topology drift. Cabled NetBox interfaces with no mapped port are counted
 *    and reported as coverage, not silently dropped.
 *  - **Absence of a discovered neighbour is weak evidence.** See DriftState.
 *
 * Everything is batched into TopologyLookups first, so a page of devices costs
 * the same fixed handful of queries as a single device.
 */
class TopologyDriftService
{
    public function __construct(
        private readonly SettingStore $settings,
        private readonly InterfaceNameNormalizer $names,
    ) {
    }

    public function forDevice(Device $device): TopologyDriftReport
    {
        $deviceId = (int) $device->device_id;

        return $this->forDeviceIds([$deviceId])[$deviceId] ?? TopologyDriftReport::empty();
    }

    /**
     * @param  array<int, int>  $deviceIds
     * @return array<int, TopologyDriftReport>  keyed by LibreNMS device id
     */
    public function forDeviceIds(array $deviceIds): array
    {
        $deviceIds = array_values(array_unique(array_map('intval', $deviceIds)));

        if ($deviceIds === []) {
            return [];
        }

        if (! $this->settings->bool('display.topology_drift', true)) {
            return $this->sameReportForAll(
                $deviceIds,
                TopologyDriftReport::unavailable('Topology comparison is switched off in the plugin settings.'),
            );
        }

        // A LibreNMS that has never run discovery has no link rows, and some
        // installations do not have the table at all. Either way the
        // comparison has no left-hand side, and saying so beats reporting
        // every documented cable as undiscovered.
        if (! Schema::hasTable('links')) {
            return $this->sameReportForAll(
                $deviceIds,
                TopologyDriftReport::unavailable(
                    'LibreNMS has no discovered-links table, so there is nothing to compare against.',
                ),
            );
        }

        $netboxDeviceIds = $this->matchedNetBoxDeviceIds($deviceIds);

        if ($netboxDeviceIds === []) {
            return $this->sameReportForAll(
                $deviceIds,
                TopologyDriftReport::unavailable('This device is not matched to NetBox.'),
            );
        }

        $lookups = $this->load($deviceIds, $netboxDeviceIds);

        $reports = [];
        foreach ($deviceIds as $deviceId) {
            $reports[$deviceId] = isset($netboxDeviceIds[$deviceId])
                ? $this->reportFor($deviceId, $netboxDeviceIds[$deviceId], $lookups)
                : TopologyDriftReport::unavailable('This device is not matched to NetBox.');
        }

        return $reports;
    }

    // ---- loading ----

    /**
     * @param  array<int, int>  $deviceIds
     * @return array<int, int>  LibreNMS device id => NetBox device id
     */
    private function matchedNetBoxDeviceIds(array $deviceIds): array
    {
        $mappings = DeviceMapping::query()
            ->whereIn('device_id', $deviceIds)
            ->whereNotNull('netbox_device_id')
            ->get(['device_id', 'netbox_device_id', 'state']);

        $matched = [];
        foreach ($mappings as $mapping) {
            if ($mapping->netbox_device_id === null || ! $mapping->state()->isResolved()) {
                continue;
            }

            $matched[(int) $mapping->device_id] = $mapping->netbox_device_id;
        }

        return $matched;
    }

    /**
     * @param  array<int, int>  $deviceIds
     * @param  array<int, int>  $netboxDeviceIds
     */
    private function load(array $deviceIds, array $netboxDeviceIds): TopologyLookups
    {
        $portToInterface = [];
        $interfaceToPort = [];
        $mappings = InterfaceMapping::query()
            ->whereIn('device_id', $deviceIds)
            ->whereNotNull('netbox_interface_id')
            ->get(['port_id', 'device_id', 'netbox_interface_id', 'state']);

        foreach ($mappings as $mapping) {
            if ($mapping->netbox_interface_id === null || ! $mapping->state()->isResolved()) {
                continue;
            }

            $portToInterface[$mapping->port_id] = $mapping->netbox_interface_id;
            $interfaceToPort[$mapping->netbox_interface_id] = $mapping->port_id;
        }

        $interfacesByDevice = [];
        $farEndIds = [];
        $netboxInterfaces = NetBoxInterface::query()
            ->whereIn('netbox_device_id', array_values($netboxDeviceIds))
            ->get(['netbox_interface_id', 'netbox_device_id', 'name', 'connection_json']);

        foreach ($netboxInterfaces as $interface) {
            $interfacesByDevice[$interface->netbox_device_id][] = $interface;

            $data = $interface->connection_json;
            if (is_array($data) && is_int($data['remote_device_id'] ?? null)) {
                $farEndIds[$data['remote_device_id']] = true;
            }
        }

        $portNames = [];
        $ports = Port::query()
            ->whereIn('device_id', $deviceIds)
            ->where('deleted', 0)
            ->get(['port_id', 'device_id', 'ifName', 'ifDescr']);

        foreach ($ports as $port) {
            $portNames[(int) $port->port_id] = $port->ifName ?? $port->ifDescr;
        }

        $linksByPort = [];
        $discoveredIds = [];
        $links = DiscoveredLink::query()
            ->whereIn('local_device_id', $deviceIds)
            ->whereNotNull('local_port_id')
            ->get();

        foreach ($links as $link) {
            if ($link->local_port_id === null) {
                continue;
            }

            // LibreNMS keeps rows for links it no longer sees. They are
            // history, not observation, so they cannot contradict NetBox.
            if ($link->active === false) {
                continue;
            }

            $linksByPort[$link->local_port_id] = $link;

            $remoteId = $link->remoteDeviceId();
            if ($remoteId !== null) {
                $discoveredIds[$remoteId] = true;
            }
        }

        return new TopologyLookups(
            portToInterface: $portToInterface,
            interfaceToPort: $interfaceToPort,
            interfacesByDevice: $interfacesByDevice,
            portNames: $portNames,
            linksByPort: $linksByPort,
            farEndLibrenmsIds: $this->farEndLibrenmsIds(array_keys($farEndIds)),
            discoveredNames: $this->discoveredDeviceNames(array_keys($discoveredIds)),
        );
    }

    /**
     * The LibreNMS device each far-end NetBox device maps to.
     *
     * Only the mapping is needed: the far end's *name* comes from the cached
     * connection payload, which the interface sync writes alongside the id.
     * Only resolved mappings count — an ambiguous match must not silently
     * become one of its candidates in a comparison.
     *
     * @param  array<int, int>  $netboxDeviceIds
     * @return array<int, int>
     */
    private function farEndLibrenmsIds(array $netboxDeviceIds): array
    {
        if ($netboxDeviceIds === []) {
            return [];
        }

        $librenms = [];
        $mappings = DeviceMapping::query()
            ->whereIn('netbox_device_id', $netboxDeviceIds)
            ->get(['device_id', 'netbox_device_id', 'state']);

        foreach ($mappings as $mapping) {
            if ($mapping->netbox_device_id === null || ! $mapping->state()->isResolved()) {
                continue;
            }

            $librenms[$mapping->netbox_device_id] = (int) $mapping->device_id;
        }

        return $librenms;
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, string>
     */
    private function discoveredDeviceNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = [];
        $devices = Device::query()->whereIn('device_id', $ids)->get(['device_id', 'hostname', 'sysName']);

        foreach ($devices as $device) {
            $names[(int) $device->device_id] = (string) ($device->sysName ?: $device->hostname);
        }

        return $names;
    }

    // ---- comparison ----

    private function reportFor(int $deviceId, int $netboxDeviceId, TopologyLookups $lookups): TopologyDriftReport
    {
        $findings = [];
        $uncompared = 0;
        $seenPorts = [];

        // NetBox's side, anchored to the LibreNMS port each interface maps to.
        foreach ($lookups->interfacesOf($netboxDeviceId) as $interface) {
            $connection = $this->documentedFarEnd($interface);
            if ($connection === null) {
                continue;
            }

            $portId = $lookups->portFor($interface->netbox_interface_id);
            if ($portId === null) {
                // A documented cable we cannot anchor to anything LibreNMS polls.
                $uncompared++;

                continue;
            }

            $seenPorts[$portId] = true;
            $findings[] = $this->compare($deviceId, $portId, $connection, $lookups->linkOn($portId), $lookups);
        }

        // LibreNMS's side: neighbours on mapped ports NetBox documents no cable
        // for. Ports without a mapping are skipped, not guessed at.
        foreach ($lookups->linksByPort as $portId => $link) {
            if ($link->local_device_id !== $deviceId || isset($seenPorts[$portId])) {
                continue;
            }

            if (! $lookups->portIsMapped($portId)) {
                continue;
            }

            $findings[] = new TopologyDrift(
                state: DriftState::NotDocumented,
                portId: $portId,
                portName: $lookups->portName($portId),
                deviceId: $deviceId,
                discoveredRemoteDevice: $this->discoveredLabel($link, $lookups),
                discoveredRemoteInterface: $this->remotePort($link),
                discoveredRemoteDeviceId: $link->remoteDeviceId(),
                protocol: $link->protocol,
                reason: 'LibreNMS discovered a neighbour here; NetBox documents no cable on the '
                    .'mapped interface.',
            );
        }

        return new TopologyDriftReport(findings: $findings, uncomparedInterfaces: $uncompared);
    }

    /**
     * The far end NetBox documents, but only when it is a device interface we
     * can name. A cable to a patch panel or a circuit termination is not
     * something LLDP could ever confirm, so it is not compared at all.
     *
     * @return array<string, mixed>|null
     */
    private function documentedFarEnd(NetBoxInterface $interface): ?array
    {
        $data = $interface->connection_json;

        if (! is_array($data) || ($data['documented'] ?? false) !== true) {
            return null;
        }

        if (($data['termination_type'] ?? null) !== 'dcim.interface') {
            return null;
        }

        $device = $data['remote_device'] ?? null;
        if (! is_string($device) || trim($device) === '') {
            return null;
        }

        return $data;
    }

    /** @param  array<string, mixed>  $connection */
    private function compare(
        int $deviceId,
        int $portId,
        array $connection,
        ?DiscoveredLink $link,
        TopologyLookups $lookups,
    ): TopologyDrift {
        $farEndId = is_int($connection['remote_device_id'] ?? null) ? $connection['remote_device_id'] : null;
        $netboxDevice = is_string($connection['remote_device'] ?? null) ? $connection['remote_device'] : null;
        $netboxInterface = is_string($connection['remote_interface'] ?? null)
            ? $connection['remote_interface']
            : null;
        $netboxLibrenmsId = $lookups->farEndLibrenmsId($farEndId);
        $portName = $lookups->portName($portId);

        if ($link === null) {
            return new TopologyDrift(
                state: DriftState::NotDiscovered,
                portId: $portId,
                portName: $portName,
                deviceId: $deviceId,
                netboxRemoteDevice: $netboxDevice,
                netboxRemoteInterface: $netboxInterface,
                netboxRemoteLibrenmsDeviceId: $netboxLibrenmsId,
                reason: 'NetBox documents this cable; LibreNMS has discovered no neighbour on this port.',
            );
        }

        $discovered = $this->discoveredLabel($link, $lookups);
        $remotePort = $this->remotePort($link);

        $state = DriftState::Match;
        $reason = null;

        $sameDevice = $this->sameDevice($netboxLibrenmsId, $netboxDevice, $link, $lookups);

        if ($sameDevice === null) {
            $state = DriftState::NotComparable;
            $reason = 'The far end could not be identified on both sides, so the two answers '
                .'cannot be compared.';
        } elseif ($sameDevice === false) {
            $state = DriftState::WrongNeighbour;
            $reason = 'NetBox documents a cable to '.($netboxDevice ?? 'another device')
                .'; LibreNMS discovered '.($discovered ?? 'a different device').'.';
        } elseif ($netboxInterface === null || $remotePort === null) {
            $reason = 'The far-end device agrees. Neither side named an interface to compare.';
        } elseif (! $this->names->equivalent($netboxInterface, $remotePort)) {
            $state = DriftState::WrongNeighbour;
            $reason = 'The far-end device agrees, but NetBox documents '.$netboxInterface
                .' and LibreNMS discovered '.$remotePort.'.';
        }

        return new TopologyDrift(
            state: $state,
            portId: $portId,
            portName: $portName,
            deviceId: $deviceId,
            netboxRemoteDevice: $netboxDevice,
            netboxRemoteInterface: $netboxInterface,
            netboxRemoteLibrenmsDeviceId: $netboxLibrenmsId,
            discoveredRemoteDevice: $discovered,
            discoveredRemoteInterface: $remotePort,
            discoveredRemoteDeviceId: $link->remoteDeviceId(),
            protocol: $link->protocol,
            reason: $reason,
        );
    }

    /**
     * Do the two systems name the same far-end device?
     *
     * True or false when there is evidence, null when there is not. Device ids
     * are preferred over names: two devices can share a hostname prefix, but a
     * LibreNMS device id is unambiguous.
     */
    private function sameDevice(
        ?int $netboxLibrenmsId,
        ?string $netboxDeviceName,
        DiscoveredLink $link,
        TopologyLookups $lookups,
    ): ?bool {
        $discoveredId = $link->remoteDeviceId();

        if ($netboxLibrenmsId !== null && $discoveredId !== null) {
            return $netboxLibrenmsId === $discoveredId;
        }

        // One side is a device LibreNMS does not monitor, so fall back to the
        // names, compared the way device matching compares them.
        $netboxName = Hostname::shortNameOrSelf($netboxDeviceName);
        $discoveredName = Hostname::shortNameOrSelf(
            $lookups->discoveredName($discoveredId) ?? $link->remote_hostname,
        );

        if ($netboxName === null || $discoveredName === null) {
            return null;
        }

        return $netboxName === $discoveredName;
    }

    private function discoveredLabel(DiscoveredLink $link, TopologyLookups $lookups): ?string
    {
        $name = $lookups->discoveredName($link->remoteDeviceId());
        if ($name !== null && trim($name) !== '') {
            return $name;
        }

        $hostname = $link->remote_hostname;

        return is_string($hostname) && trim($hostname) !== '' ? trim($hostname) : null;
    }

    private function remotePort(DiscoveredLink $link): ?string
    {
        $port = $link->remote_port;

        return is_string($port) && trim($port) !== '' ? trim($port) : null;
    }

    /**
     * @param  array<int, int>  $deviceIds
     * @return array<int, TopologyDriftReport>
     */
    private function sameReportForAll(array $deviceIds, TopologyDriftReport $report): array
    {
        $reports = [];
        foreach ($deviceIds as $deviceId) {
            $reports[$deviceId] = $report;
        }

        return $reports;
    }
}
