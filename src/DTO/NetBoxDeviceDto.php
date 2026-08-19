<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

/**
 * A NetBox device, reduced to the fields this plugin uses.
 *
 * Nothing beyond the normalizer ever sees raw NetBox JSON, which is what keeps
 * a NetBox schema change from reaching the matcher, the comparison engine or
 * the views.
 */
final readonly class NetBoxDeviceDto
{
    /**
     * @param  array<int, string>  $tags
     * @param  array<string, mixed>  $customFields
     */
    public function __construct(
        public int $netboxDeviceId,
        public ?string $name,
        public ?string $nameNormalized,
        public ?string $shortNameNormalized,
        public ?string $displayName,
        public ?string $status,
        public ?string $roleName,
        public ?string $siteName,
        public ?string $locationName,
        public ?string $tenantName,
        public ?string $manufacturer,
        public ?string $deviceType,
        public ?string $platform,
        public ?string $serial,
        public ?string $assetTag,
        public ?string $rackName,
        public ?string $rackPosition,
        public ?string $primaryIp4,
        public ?string $primaryIp6,
        public ?string $primaryIp4Cidr,
        public ?string $primaryIp6Cidr,
        public ?string $oobIp,
        public array $tags = [],
        public array $customFields = [],
        public ?string $netboxUrl = null,
        public ?string $netboxLastUpdatedAt = null,
    ) {
    }

    /**
     * Row shape for the cache table. Column names match the migration so the
     * sync service can upsert without an intermediate mapping step.
     *
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'netbox_device_id' => $this->netboxDeviceId,
            'name' => $this->name,
            'name_normalized' => $this->nameNormalized,
            'short_name_normalized' => $this->shortNameNormalized,
            'display_name' => $this->displayName,
            'status' => $this->status,
            'role_name' => $this->roleName,
            'site_name' => $this->siteName,
            'location_name' => $this->locationName,
            'tenant_name' => $this->tenantName,
            'manufacturer' => $this->manufacturer,
            'device_type' => $this->deviceType,
            'platform' => $this->platform,
            'serial' => $this->serial,
            'asset_tag' => $this->assetTag,
            'rack_name' => $this->rackName,
            'rack_position' => $this->rackPosition,
            'primary_ip4' => $this->primaryIp4,
            'primary_ip6' => $this->primaryIp6,
            'primary_ip4_cidr' => $this->primaryIp4Cidr,
            'primary_ip6_cidr' => $this->primaryIp6Cidr,
            'oob_ip' => $this->oobIp,
            'tags_json' => json_encode($this->tags),
            'custom_fields_json' => json_encode($this->customFields),
            'netbox_url' => $this->netboxUrl,
            'netbox_last_updated_at' => $this->netboxLastUpdatedAt,
        ];
    }

    /** Change detector: identical hash means the row needs no write. */
    public function sourceHash(): string
    {
        return hash('sha256', (string) json_encode($this->toRow()));
    }
}
