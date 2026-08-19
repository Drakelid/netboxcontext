<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers;

/**
 * Cable and far-end information from a NetBox interface payload.
 *
 * NetBox exposes two different things and they are easy to confuse:
 *
 *   link_peers          — what is on the other end of *this cable*, which for
 *                         a patched circuit is a front port, not a device.
 *   connected_endpoints — what is on the other end of the whole *path*, after
 *                         NetBox has traced through panels and terminations.
 *
 * The path endpoint is what an engineer wants, so it is preferred; the cable
 * peer is the fallback and is labelled as such. A cable that ends on anything
 * other than a device interface is described honestly rather than being
 * flattened into a fake device/interface pair.
 */
class ConnectionNormalizer
{
    /**
     * @param  array<string, mixed>  $payload  a NetBox interface object
     * @return array<string, mixed>|null
     */
    public function normalize(array $payload): ?array
    {
        $cable = FieldReader::object($payload, 'cable');
        $endpoints = FieldReader::list($payload, 'connected_endpoints');
        $peers = FieldReader::list($payload, 'link_peers');

        if ($cable === [] && $endpoints === [] && $peers === []) {
            return null;
        }

        $endpointType = FieldReader::string($payload, 'connected_endpoints_type');
        $peerType = FieldReader::string($payload, 'link_peers_type');

        $endpoint = $this->firstObject($endpoints);
        $peer = $this->firstObject($peers);

        // Prefer the traced path endpoint; fall back to the direct cable peer.
        $useEndpoint = $endpoint !== [] && $endpointType !== null;
        $target = $useEndpoint ? $endpoint : $peer;
        $type = $useEndpoint ? $endpointType : $peerType;

        $connection = [
            'documented' => true,
            'termination_type' => $type,
            'termination_type_label' => $this->typeLabel($type),
            'traced' => $useEndpoint,
            'reachable' => FieldReader::bool($payload, 'connected_endpoints_reachable'),
        ];

        if ($target !== []) {
            $connection += $this->describeTarget($target, $type);
        }

        return $connection + ['cable' => $this->cable($cable)];
    }

    /**
     * @param  array<string, mixed>  $target
     * @return array<string, mixed>
     */
    private function describeTarget(array $target, ?string $type): array
    {
        $display = FieldReader::string($target, 'display') ?? FieldReader::string($target, 'name');

        return match ($type) {
            'dcim.interface' => [
                'remote_device' => FieldReader::nestedName($target, 'device'),
                'remote_device_id' => FieldReader::nestedId($target, 'device'),
                'remote_interface' => FieldReader::string($target, 'name'),
                'remote_interface_id' => FieldReader::int($target, 'id'),
            ],
            'circuits.circuittermination' => [
                'circuit_id' => FieldReader::nestedId($target, 'circuit'),
                'circuit_cid' => FieldReader::nestedName($target, 'circuit')
                    ?? FieldReader::string(FieldReader::object($target, 'circuit'), 'cid'),
                'term_side' => FieldReader::string($target, 'term_side'),
                'endpoint_description' => $display,
            ],
            'dcim.frontport', 'dcim.rearport' => [
                'remote_device' => FieldReader::nestedName($target, 'device'),
                'endpoint_description' => $this->portDescription($target, $display),
            ],
            default => [
                'endpoint_description' => $display,
                'remote_device' => FieldReader::nestedName($target, 'device'),
            ],
        };
    }

    /** @param  array<string, mixed>  $target */
    private function portDescription(array $target, ?string $display): ?string
    {
        $device = FieldReader::nestedName($target, 'device');
        $port = FieldReader::string($target, 'name') ?? $display;

        if ($device !== null && $port !== null) {
            return $device.' / '.$port;
        }

        return $port ?? $device;
    }

    /**
     * @param  array<string, mixed>  $cable
     * @return array<string, mixed>|null
     */
    private function cable(array $cable): ?array
    {
        if ($cable === []) {
            return null;
        }

        $id = FieldReader::int($cable, 'id');
        $label = FieldReader::string($cable, 'label') ?? FieldReader::string($cable, 'display');

        return [
            'id' => $id,
            // A cable with no label is still worth naming; NetBox shows "#123".
            'label' => $label ?? ($id === null ? null : '#'.$id),
            'status' => FieldReader::choice($cable, 'status'),
            'type' => FieldReader::choice($cable, 'type'),
        ];
    }

    /**
     * @param  array<int, mixed>  $list
     * @return array<string, mixed>
     */
    private function firstObject(array $list): array
    {
        foreach ($list as $item) {
            if (is_array($item) && $item !== []) {
                return $item;
            }
        }

        return [];
    }

    private function typeLabel(?string $type): ?string
    {
        return match ($type) {
            null => null,
            'dcim.interface' => 'Interface',
            'dcim.frontport' => 'Front port',
            'dcim.rearport' => 'Rear port',
            'dcim.consoleport' => 'Console port',
            'dcim.consoleserverport' => 'Console server port',
            'dcim.powerport' => 'Power port',
            'dcim.poweroutlet' => 'Power outlet',
            'dcim.powerfeed' => 'Power feed',
            'circuits.circuittermination' => 'Circuit termination',
            default => ucfirst(str_replace(['dcim.', 'circuits.', '_'], ['', '', ' '], $type)),
        };
    }
}
