<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Context;

use App\Models\Device;
use Illuminate\Support\Facades\Log;
use LibreNMS\Plugins\NetBoxContext\Contracts\DeviceContextProviderInterface;
use LibreNMS\Plugins\NetBoxContext\DTO\CacheFreshness;
use LibreNMS\Plugins\NetBoxContext\DTO\DeviceContext;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Enums\MatchMethod;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxDevice;
use LibreNMS\Plugins\NetBoxContext\Services\Comparison\ComparisonService;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\DeviceMatcher;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Services\Topology\TopologyDriftService;
use LibreNMS\Plugins\NetBoxContext\Support\CustomFieldFormatter;
use Throwable;

/**
 * Assembles the device overview panel's data.
 *
 * Two indexed queries to resolve the device — the mapping, and the cached
 * NetBox device — plus a fixed handful more for the connection list and the
 * topology comparison when the device is matched and both are enabled. Every
 * one of them is a batched read of a local table: no NetBox call ever happens
 * here, so an outage shows as stale context, not as a slow or broken LibreNMS
 * page.
 */
class DeviceContextService implements DeviceContextProviderInterface
{
    public function __construct(
        private readonly ComparisonService $comparison,
        private readonly FreshnessService $freshness,
        private readonly DeviceMatcher $matcher,
        private readonly SettingStore $settings,
        private readonly ConnectionListService $connections,
        private readonly TopologyDriftService $drift,
    ) {
    }

    public function forDevice(Device $device): DeviceContext
    {
        $freshness = $this->freshness->for(SyncType::Devices);

        try {
            return $this->build($device, $freshness);
        } catch (Throwable $e) {
            // The panel is context, not core function: it degrades, it does
            // not take the device page down with it.
            Log::error('netbox-context: device context failed for device '.$device->device_id.': '.$e->getMessage());

            return DeviceContext::unavailable(
                (int) $device->device_id,
                $freshness,
                'NetBox context could not be prepared for this device.',
            );
        }
    }

    public function netboxDeviceIdFor(int $deviceId): ?int
    {
        $mapping = DeviceMapping::query()->where('device_id', $deviceId)->first(['netbox_device_id', 'state']);

        return $mapping?->state()->isResolved() ? $mapping->netbox_device_id : null;
    }

    private function build(Device $device, CacheFreshness $freshness): DeviceContext
    {
        $mapping = DeviceMapping::query()->where('device_id', $device->device_id)->first();

        if ($mapping === null || $mapping->netbox_device_id === null) {
            return new DeviceContext(
                deviceId: (int) $device->device_id,
                state: $mapping?->state() ?? MappingState::Unmatched,
                netboxDevice: null,
                freshness: $freshness,
                candidates: $mapping?->candidates() ?? [],
                diagnostics: $this->matcher->diagnostics($device),
                matchReason: $mapping?->match_reason,
            );
        }

        $netbox = NetBoxDevice::query()->where('netbox_device_id', $mapping->netbox_device_id)->first();

        if ($netbox === null) {
            // The mapping outlived the cached object: normally a NetBox device
            // that was deleted, or a cache that has not been synced yet.
            return new DeviceContext(
                deviceId: (int) $device->device_id,
                state: MappingState::Stale,
                netboxDevice: null,
                freshness: $freshness,
                diagnostics: $this->matcher->diagnostics($device),
                matchReason: 'The mapped NetBox device is no longer in the local cache.',
            );
        }

        $comparisons = $this->settings->bool('display.device_consistency', true)
            ? $this->comparison->compareDevice($device, $netbox)
            : [];

        $customFields = $this->settings->bool('display.custom_fields', true)
            ? CustomFieldFormatter::prepare(
                $netbox->customFields(),
                array_values(array_filter($this->settings->array('display.device_custom_fields'), 'is_string')),
            )
            : [];

        return new DeviceContext(
            deviceId: (int) $device->device_id,
            state: $netbox->is_stale ? MappingState::Stale : $mapping->state(),
            netboxDevice: $netbox,
            freshness: $freshness,
            comparisons: $comparisons,
            customFields: $customFields,
            candidates: $mapping->candidates(),
            diagnostics: [],
            matchReason: $mapping->match_reason,
            matchConfidence: $mapping->match_confidence,
            matchMethodLabel: $this->methodLabel($mapping->match_method),
            netboxUrl: $netbox->netbox_url,
            connections: $this->connections->forNetBoxDevice($netbox->netbox_device_id),
            drift: $this->drift->forDevice($device),
        );
    }

    private function methodLabel(?string $method): ?string
    {
        return $method === null ? null : (MatchMethod::tryFrom($method)?->label() ?? $method);
    }
}
