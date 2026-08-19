<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers;

use LibreNMS\Plugins\NetBoxContext\DTO\NetBoxDeviceDto;
use LibreNMS\Plugins\NetBoxContext\Support\Hostname;
use LibreNMS\Plugins\NetBoxContext\Support\IpAddress;
use LibreNMS\Plugins\NetBoxContext\Support\NetBoxUrl;

/**
 * Raw NetBox device JSON to NetBoxDeviceDto.
 *
 * Handles the field moves between supported NetBox releases: `device_role`
 * became `role` in 3.6, and `oob_ip` only exists from 3.5. Anything absent
 * becomes null rather than an error, because a partially filled NetBox is the
 * normal case, not an exception.
 */
class DeviceNormalizer
{
    public function __construct(private readonly ?string $baseUrl = null)
    {
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function normalize(array $payload): ?NetBoxDeviceDto
    {
        $id = FieldReader::int($payload, 'id');
        if ($id === null) {
            // Without an id there is nothing to key the cache on.
            return null;
        }

        $name = FieldReader::string($payload, 'name', 255);
        $primaryIp4Raw = FieldReader::string(FieldReader::object($payload, 'primary_ip4'), 'address');
        $primaryIp6Raw = FieldReader::string(FieldReader::object($payload, 'primary_ip6'), 'address');
        $oobRaw = FieldReader::string(FieldReader::object($payload, 'oob_ip'), 'address');

        return new NetBoxDeviceDto(
            netboxDeviceId: $id,
            name: $name,
            nameNormalized: Hostname::normalize($name),
            shortNameNormalized: Hostname::shortName($name),
            displayName: FieldReader::string($payload, 'display', 255) ?? $name,
            status: FieldReader::choice($payload, 'status'),
            roleName: FieldReader::nestedName($payload, 'role', 'device_role'),
            siteName: FieldReader::nestedName($payload, 'site'),
            locationName: FieldReader::nestedName($payload, 'location'),
            tenantName: FieldReader::nestedName($payload, 'tenant'),
            manufacturer: FieldReader::nestedName(FieldReader::object($payload, 'device_type'), 'manufacturer'),
            deviceType: FieldReader::nestedName($payload, 'device_type'),
            platform: FieldReader::nestedName($payload, 'platform'),
            serial: FieldReader::string($payload, 'serial', 128),
            assetTag: FieldReader::string($payload, 'asset_tag', 128),
            rackName: FieldReader::nestedName($payload, 'rack'),
            rackPosition: $this->rackPosition($payload),
            primaryIp4: IpAddress::canonical($primaryIp4Raw),
            primaryIp6: IpAddress::canonical($primaryIp6Raw),
            primaryIp4Cidr: $primaryIp4Raw,
            primaryIp6Cidr: $primaryIp6Raw,
            oobIp: IpAddress::canonical($oobRaw),
            tags: FieldReader::tags($payload),
            customFields: FieldReader::customFields($payload),
            netboxUrl: NetBoxUrl::objectUrl($this->baseUrl, 'dcim/devices', $id),
            netboxLastUpdatedAt: FieldReader::lastUpdated($payload),
        );
    }

    /**
     * "U32" from NetBox's numeric rack position, keeping half-U positions
     * readable. Absent for devices that are not racked.
     *
     * @param  array<string, mixed>  $payload
     */
    private function rackPosition(array $payload): ?string
    {
        $position = $payload['position'] ?? null;
        if (! is_numeric($position)) {
            return null;
        }

        $value = (float) $position;
        if ($value <= 0.0) {
            return null;
        }

        return 'U'.(fmod($value, 1.0) === 0.0 ? (string) (int) $value : rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.'));
    }
}
