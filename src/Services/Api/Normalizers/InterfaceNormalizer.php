<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers;

use LibreNMS\Plugins\NetBoxContext\DTO\NetBoxInterfaceDto;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\InterfaceNameNormalizer;
use LibreNMS\Plugins\NetBoxContext\Support\NetBoxUrl;
use LibreNMS\Plugins\NetBoxContext\Support\Speed;

class InterfaceNormalizer
{
    public function __construct(
        private readonly InterfaceNameNormalizer $names,
        private readonly ConnectionNormalizer $connections,
        private readonly ?string $baseUrl = null,
    ) {
    }

    /** @param  array<string, mixed>  $payload */
    public function normalize(array $payload): ?NetBoxInterfaceDto
    {
        $id = FieldReader::int($payload, 'id');
        $deviceId = FieldReader::nestedId($payload, 'device');

        if ($id === null || $deviceId === null) {
            // An interface with no parent device cannot be scoped to a
            // LibreNMS device, and matching across devices is never allowed.
            return null;
        }

        $name = FieldReader::string($payload, 'name', 255);
        $connection = $this->connections->normalize($payload);

        return new NetBoxInterfaceDto(
            netboxInterfaceId: $id,
            netboxDeviceId: $deviceId,
            name: $name,
            nameNormalized: $this->names->normalize($name),
            nameCanonical: $this->names->canonical($name),
            label: FieldReader::string($payload, 'label', 255),
            description: FieldReader::string($payload, 'description', 512),
            enabled: FieldReader::bool($payload, 'enabled'),
            type: FieldReader::string(FieldReader::object($payload, 'type'), 'value')
                ?? FieldReader::string($payload, 'type', 128),
            typeLabel: FieldReader::string(FieldReader::object($payload, 'type'), 'label'),
            // NetBox stores interface speed in kbit/s; everything downstream
            // works in bit/s.
            speed: Speed::fromNetBoxKbps($payload['speed'] ?? null),
            mtu: FieldReader::int($payload, 'mtu'),
            mode: FieldReader::choice($payload, 'mode'),
            untaggedVlan: $this->vlan(FieldReader::object($payload, 'untagged_vlan')),
            taggedVlans: $this->vlans(FieldReader::list($payload, 'tagged_vlans')),
            ipAddresses: [],
            vrf: $this->vrf(FieldReader::object($payload, 'vrf')),
            tags: FieldReader::tags($payload),
            customFields: FieldReader::customFields($payload),
            connection: $connection,
            cable: $connection['cable'] ?? null,
            circuitNetboxId: $this->circuitId($connection),
            netboxUrl: NetBoxUrl::objectUrl($this->baseUrl, 'dcim/interfaces', $id),
            netboxLastUpdatedAt: FieldReader::lastUpdated($payload),
        );
    }

    /**
     * @param  array<string, mixed>  $vlan
     * @return array<string, mixed>|null
     */
    private function vlan(array $vlan): ?array
    {
        if ($vlan === []) {
            return null;
        }

        $vid = FieldReader::int($vlan, 'vid');
        $name = FieldReader::string($vlan, 'name') ?? FieldReader::string($vlan, 'display');

        if ($vid === null && $name === null) {
            return null;
        }

        return ['vid' => $vid, 'name' => $name];
    }

    /**
     * @param  array<int, mixed>  $vlans
     * @return array<int, array<string, mixed>>
     */
    private function vlans(array $vlans): array
    {
        $normalized = [];

        foreach ($vlans as $vlan) {
            if (! is_array($vlan)) {
                continue;
            }

            $entry = $this->vlan($vlan);
            if ($entry !== null) {
                $normalized[] = $entry;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $vrf
     * @return array<string, mixed>|null
     */
    private function vrf(array $vrf): ?array
    {
        if ($vrf === []) {
            return null;
        }

        $name = FieldReader::string($vrf, 'name') ?? FieldReader::string($vrf, 'display');

        return $name === null ? null : ['id' => FieldReader::int($vrf, 'id'), 'name' => $name];
    }

    /** @param  array<string, mixed>|null  $connection */
    private function circuitId(?array $connection): ?int
    {
        $id = $connection['circuit_id'] ?? null;

        return is_int($id) ? $id : null;
    }
}
