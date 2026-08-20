<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Topology;

use LibreNMS\Plugins\NetBoxContext\Models\DiscoveredLink;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxInterface;

/**
 * Everything TopologyDriftService loads up front, in one typed shape.
 *
 * An implementation detail of the comparison rather than a published DTO: it
 * exists so a batch of devices is resolved in a fixed set of queries and the
 * per-device pass is pure lookups, with no array-of-mixed guesswork about what
 * is in it.
 */
final readonly class TopologyLookups
{
    /**
     * @param  array<int, int>  $portToInterface  LibreNMS port id => NetBox interface id
     * @param  array<int, int>  $interfaceToPort  NetBox interface id => LibreNMS port id
     * @param  array<int, array<int, NetBoxInterface>>  $interfacesByDevice  keyed by NetBox device id
     * @param  array<int, string|null>  $portNames  LibreNMS port id => name
     * @param  array<int, DiscoveredLink>  $linksByPort  LibreNMS port id => active link
     * @param  array<int, int>  $farEndLibrenmsIds  NetBox device id => LibreNMS device id
     * @param  array<int, string>  $discoveredNames  LibreNMS device id => display name
     */
    public function __construct(
        public array $portToInterface = [],
        public array $interfaceToPort = [],
        public array $interfacesByDevice = [],
        public array $portNames = [],
        public array $linksByPort = [],
        public array $farEndLibrenmsIds = [],
        public array $discoveredNames = [],
    ) {
    }

    /** @return array<int, NetBoxInterface> */
    public function interfacesOf(int $netboxDeviceId): array
    {
        return $this->interfacesByDevice[$netboxDeviceId] ?? [];
    }

    public function portFor(int $netboxInterfaceId): ?int
    {
        return $this->interfaceToPort[$netboxInterfaceId] ?? null;
    }

    public function portIsMapped(int $portId): bool
    {
        return isset($this->portToInterface[$portId]);
    }

    public function portName(int $portId): ?string
    {
        return $this->portNames[$portId] ?? null;
    }

    public function linkOn(int $portId): ?DiscoveredLink
    {
        return $this->linksByPort[$portId] ?? null;
    }

    /** The LibreNMS device a NetBox far end resolves to, when there is one. */
    public function farEndLibrenmsId(?int $netboxDeviceId): ?int
    {
        if ($netboxDeviceId === null) {
            return null;
        }

        return $this->farEndLibrenmsIds[$netboxDeviceId] ?? null;
    }

    public function discoveredName(?int $librenmsDeviceId): ?string
    {
        if ($librenmsDeviceId === null) {
            return null;
        }

        return $this->discoveredNames[$librenmsDeviceId] ?? null;
    }
}
