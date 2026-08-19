<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Matching;

use App\Models\Device;
use App\Models\Port;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use LibreNMS\Plugins\NetBoxContext\DTO\MatchResult;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;

/**
 * Applies the matchers across the whole installation and persists the result.
 *
 * Runs after a sync, and on demand. Devices are walked in chunks; each matched
 * device's ports are matched against a single per-device index, so the cost is
 * linear in ports and never compares one device's ports with another's.
 *
 * Manual and locked mappings are re-stamped as verified but never repointed.
 */
class MatchingService
{
    public function __construct(
        private readonly DeviceMatcher $deviceMatcher,
        private readonly InterfaceMatcher $interfaceMatcher,
        private readonly SettingStore $settings,
    ) {
    }

    /**
     * @return array{devices: array<string, int>, interfaces: array<string, int>}
     */
    public function matchAll(?int $onlyDeviceId = null): array
    {
        $deviceStats = ['matched' => 0, 'ambiguous' => 0, 'unmatched' => 0, 'manual' => 0];
        $interfaceStats = ['matched' => 0, 'ambiguous' => 0, 'unmatched' => 0, 'manual' => 0];

        $query = Device::query()->select(['device_id', 'hostname', 'sysName', 'ip', 'overwrite_ip', 'serial']);
        if ($onlyDeviceId !== null) {
            $query->where('device_id', $onlyDeviceId);
        }

        $query->orderBy('device_id')->chunkById(200, function ($devices) use (&$deviceStats, &$interfaceStats): void {
            $mappings = DeviceMapping::query()
                ->whereIn('device_id', $devices->pluck('device_id'))
                ->get()
                ->keyBy('device_id');

            foreach ($devices as $device) {
                /** @var DeviceMapping|null $existing */
                $existing = $mappings->get($device->device_id);
                $result = $this->deviceMatcher->match($device, $existing);
                $mapping = $this->persistDeviceMapping((int) $device->device_id, $result, $existing);

                $this->tally($deviceStats, $result->state);

                if ($mapping->netbox_device_id !== null) {
                    $this->matchInterfaces((int) $device->device_id, (int) $mapping->netbox_device_id, $interfaceStats);
                }
            }
        }, 'device_id');

        Log::info(sprintf(
            'netbox-context: matching complete devices_matched=%d devices_ambiguous=%d devices_unmatched=%d interfaces_matched=%d interfaces_ambiguous=%d interfaces_unmatched=%d',
            $deviceStats['matched'] + $deviceStats['manual'],
            $deviceStats['ambiguous'],
            $deviceStats['unmatched'],
            $interfaceStats['matched'] + $interfaceStats['manual'],
            $interfaceStats['ambiguous'],
            $interfaceStats['unmatched'],
        ));

        return ['devices' => $deviceStats, 'interfaces' => $interfaceStats];
    }

    /**
     * Match one device's ports against one NetBox device.
     *
     * @param  array<string, int>  $stats
     */
    public function matchInterfaces(int $deviceId, int $netboxDeviceId, array &$stats): void
    {
        $index = InterfaceCandidateIndex::forDevice($netboxDeviceId);

        $ports = Port::query()
            ->where('device_id', $deviceId)
            ->where('deleted', 0)
            ->select(['port_id', 'device_id', 'ifName', 'ifDescr'])
            ->orderBy('port_id');

        $ports->chunkById(500, function ($chunk) use ($deviceId, $netboxDeviceId, $index, &$stats): void {
            $mappings = InterfaceMapping::query()
                ->whereIn('port_id', $chunk->pluck('port_id'))
                ->get()
                ->keyBy('port_id');

            foreach ($chunk as $port) {
                /** @var InterfaceMapping|null $existing */
                $existing = $mappings->get($port->port_id);
                $result = $this->interfaceMatcher->match($port, $index, $existing);

                $this->persistInterfaceMapping(
                    (int) $port->port_id,
                    $deviceId,
                    $netboxDeviceId,
                    $result,
                    $existing,
                );

                $this->tally($stats, $result->state);
            }
        }, 'port_id');
    }

    private function persistDeviceMapping(int $deviceId, MatchResult $result, ?DeviceMapping $existing): DeviceMapping
    {
        $attributes = $result->toMappingAttributes() + ['last_verified_at' => Carbon::now()];

        // A protected mapping keeps its target and its manual flags; only the
        // verification stamp moves.
        if ($existing !== null && $existing->isProtected()) {
            $existing->update(['last_verified_at' => Carbon::now()]);

            return $existing;
        }

        $attributes['netbox_device_id'] = $result->netboxId;

        return DeviceMapping::query()->updateOrCreate(['device_id' => $deviceId], $attributes);
    }

    private function persistInterfaceMapping(
        int $portId,
        int $deviceId,
        int $netboxDeviceId,
        MatchResult $result,
        ?InterfaceMapping $existing,
    ): void {
        if ($existing !== null && $existing->isProtected()) {
            $existing->update(['last_verified_at' => Carbon::now()]);

            return;
        }

        InterfaceMapping::query()->updateOrCreate(
            ['port_id' => $portId],
            $result->toMappingAttributes() + [
                'device_id' => $deviceId,
                'netbox_device_id' => $netboxDeviceId,
                'netbox_interface_id' => $result->netboxId,
                'last_verified_at' => Carbon::now(),
            ],
        );
    }

    /** @param  array<string, int>  $stats */
    private function tally(array &$stats, MappingState $state): void
    {
        $key = match ($state) {
            MappingState::Matched => 'matched',
            MappingState::Manual => 'manual',
            MappingState::Ambiguous => 'ambiguous',
            default => 'unmatched',
        };

        $stats[$key]++;
    }

    /**
     * Drop mappings whose LibreNMS object no longer exists.
     *
     * Called from the cleanup path rather than from matching: a device that is
     * merely down still exists, and its mapping must survive.
     *
     * @return array{devices: int, interfaces: int}
     */
    public function pruneOrphans(): array
    {
        $devices = DeviceMapping::query()
            ->whereNotIn('device_id', Device::query()->select('device_id'))
            ->delete();

        $interfaces = InterfaceMapping::query()
            ->whereNotIn('port_id', Port::query()->select('port_id'))
            ->delete();

        return ['devices' => $devices, 'interfaces' => $interfaces];
    }

    public function staleThresholdMinutes(): int
    {
        return $this->settings->int('sync.stale_after_minutes', 60);
    }
}
