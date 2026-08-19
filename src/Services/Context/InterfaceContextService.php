<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Context;

use App\Models\Port;
use Illuminate\Support\Facades\Log;
use LibreNMS\Plugins\NetBoxContext\Contracts\InterfaceContextProviderInterface;
use LibreNMS\Plugins\NetBoxContext\DTO\CacheFreshness;
use LibreNMS\Plugins\NetBoxContext\DTO\ConnectionContext;
use LibreNMS\Plugins\NetBoxContext\DTO\InterfaceContext;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Enums\MatchMethod;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxCircuit;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxDevice;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxInterface;
use LibreNMS\Plugins\NetBoxContext\Services\Comparison\ComparisonService;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Support\CustomFieldFormatter;
use LibreNMS\Plugins\NetBoxContext\Support\NetBoxUrl;
use LibreNMS\Plugins\NetBoxContext\Support\Speed;
use Throwable;

/**
 * Assembles the port tab's data.
 *
 * Four indexed queries at most on the busy path — mapping, interface, remote
 * device (only when a cable resolves to one), circuit (only when there is one)
 * — and none of them touch NetBox.
 */
class InterfaceContextService implements InterfaceContextProviderInterface
{
    public function __construct(
        private readonly ComparisonService $comparison,
        private readonly FreshnessService $freshness,
        private readonly SettingStore $settings,
    ) {
    }

    public function forPort(Port $port): InterfaceContext
    {
        $freshness = $this->freshness->for(SyncType::Interfaces);

        try {
            return $this->build($port, $freshness);
        } catch (Throwable $e) {
            Log::error('netbox-context: interface context failed for port '.$port->port_id.': '.$e->getMessage());

            return InterfaceContext::unavailable(
                (int) $port->port_id,
                (int) $port->device_id,
                $freshness,
                'NetBox context could not be prepared for this interface.',
            );
        }
    }

    public function netboxInterfaceIdFor(int $portId): ?int
    {
        $mapping = InterfaceMapping::query()->where('port_id', $portId)->first(['netbox_interface_id', 'state']);

        return $mapping?->state()->isResolved() ? $mapping->netbox_interface_id : null;
    }

    private function build(Port $port, CacheFreshness $freshness): InterfaceContext
    {
        $mapping = InterfaceMapping::query()->where('port_id', $port->port_id)->first();

        if ($mapping === null || $mapping->netbox_interface_id === null) {
            $deviceMapped = DeviceMapping::query()
                ->where('device_id', $port->device_id)
                ->whereNotNull('netbox_device_id')
                ->exists();

            return new InterfaceContext(
                portId: (int) $port->port_id,
                deviceId: (int) $port->device_id,
                state: $mapping?->state() ?? MappingState::Unmatched,
                netboxInterface: null,
                freshness: $freshness,
                connection: ConnectionContext::none(),
                candidates: $mapping?->candidates() ?? [],
                diagnostics: [
                    'Interface name checked' => $port->ifName ?: $port->ifDescr,
                    'LibreNMS device' => (string) $port->device_id,
                ],
                matchReason: $mapping?->match_reason,
                deviceUnmatched: ! $deviceMapped,
            );
        }

        $netbox = NetBoxInterface::query()->where('netbox_interface_id', $mapping->netbox_interface_id)->first();

        if ($netbox === null) {
            return new InterfaceContext(
                portId: (int) $port->port_id,
                deviceId: (int) $port->device_id,
                state: MappingState::Stale,
                netboxInterface: null,
                freshness: $freshness,
                connection: ConnectionContext::none(),
                matchReason: 'The mapped NetBox interface is no longer in the local cache.',
            );
        }

        $maxVlans = max(1, $this->settings->int('display.max_tagged_vlans', 40));
        $taggedVlans = $this->settings->bool('display.vlans', true) ? $netbox->taggedVlanNames() : [];

        return new InterfaceContext(
            portId: (int) $port->port_id,
            deviceId: (int) $port->device_id,
            state: $netbox->is_stale ? MappingState::Stale : $mapping->state(),
            netboxInterface: $netbox,
            freshness: $freshness,
            connection: $this->settings->bool('display.connections', true)
                ? $this->connection($netbox)
                : ConnectionContext::none(),
            circuit: $this->circuit($netbox),
            comparisons: $this->settings->bool('display.interface_comparison', true)
                ? $this->comparison->compareInterface($port, $netbox)
                : [],
            customFields: $this->settings->bool('display.custom_fields', true)
                ? CustomFieldFormatter::prepare(
                    $netbox->customFields(),
                    array_values(array_filter($this->settings->array('display.interface_custom_fields'), 'is_string')),
                )
                : [],
            candidates: $mapping->candidates(),
            diagnostics: [],
            taggedVlans: array_slice($taggedVlans, 0, $maxVlans),
            ipAddresses: $netbox->ipAddressList(),
            untaggedVlan: $this->settings->bool('display.vlans', true) ? $netbox->untaggedVlanName() : null,
            vrf: $netbox->vrfName(),
            speedDisplay: Speed::format($netbox->speed),
            matchReason: $mapping->match_reason,
            matchConfidence: $mapping->match_confidence,
            matchMethodLabel: $mapping->match_method === null
                ? null
                : (MatchMethod::tryFrom($mapping->match_method)?->label() ?? $mapping->match_method),
            netboxUrl: $netbox->netbox_url,
            taggedVlansTruncated: count($taggedVlans) > $maxVlans,
        );
    }

    /**
     * Turn the stored connection blob into something the view can render.
     *
     * The remote site is resolved from the cached NetBox device rather than
     * from the interface payload, because NetBox does not include the far
     * device's site on the interface object.
     */
    private function connection(NetBoxInterface $netbox): ConnectionContext
    {
        $data = $netbox->connection_json;
        if (! is_array($data) || ($data['documented'] ?? false) !== true) {
            return ConnectionContext::none();
        }

        $cable = is_array($data['cable'] ?? null) ? $data['cable'] : [];
        $remoteDeviceId = is_int($data['remote_device_id'] ?? null) ? $data['remote_device_id'] : null;

        $remote = $remoteDeviceId === null
            ? null
            : NetBoxDevice::query()
                ->where('netbox_device_id', $remoteDeviceId)
                ->first(['netbox_device_id', 'name', 'site_name', 'location_name', 'netbox_url']);

        $base = $this->baseUrl();

        return new ConnectionContext(
            documented: true,
            terminationType: $this->stringOrNull($data['termination_type'] ?? null),
            terminationTypeLabel: $this->stringOrNull($data['termination_type_label'] ?? null),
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
        );
    }

    private function circuit(NetBoxInterface $netbox): ?NetBoxCircuit
    {
        if (! $this->settings->bool('display.circuits', true) || $netbox->circuit_netbox_id === null) {
            return null;
        }

        return NetBoxCircuit::query()->where('netbox_circuit_id', $netbox->circuit_netbox_id)->first();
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
