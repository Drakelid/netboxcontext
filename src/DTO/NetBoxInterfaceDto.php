<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

final readonly class NetBoxInterfaceDto
{
    /**
     * @param  array<string, mixed>|null  $untaggedVlan
     * @param  array<int, array<string, mixed>>  $taggedVlans
     * @param  array<int, array<string, mixed>>  $ipAddresses
     * @param  array<string, mixed>|null  $vrf
     * @param  array<int, string>  $tags
     * @param  array<string, mixed>  $customFields
     * @param  array<string, mixed>|null  $connection
     * @param  array<string, mixed>|null  $cable
     */
    public function __construct(
        public int $netboxInterfaceId,
        public int $netboxDeviceId,
        public ?string $name,
        public ?string $nameNormalized,
        public ?string $nameCanonical,
        public ?string $label,
        public ?string $description,
        public ?bool $enabled,
        public ?string $type,
        public ?string $typeLabel,
        /** bit/s, already converted from NetBox's kbit/s */
        public ?int $speed,
        public ?int $mtu,
        public ?string $mode,
        public ?array $untaggedVlan = null,
        public array $taggedVlans = [],
        public array $ipAddresses = [],
        public ?array $vrf = null,
        public array $tags = [],
        public array $customFields = [],
        public ?array $connection = null,
        public ?array $cable = null,
        public ?int $circuitNetboxId = null,
        public ?string $netboxUrl = null,
        public ?string $netboxLastUpdatedAt = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'netbox_interface_id' => $this->netboxInterfaceId,
            'netbox_device_id' => $this->netboxDeviceId,
            'name' => $this->name,
            'name_normalized' => $this->nameNormalized,
            'name_canonical' => $this->nameCanonical,
            'label' => $this->label,
            'description' => $this->description,
            'enabled' => $this->enabled,
            'type' => $this->type,
            'type_label' => $this->typeLabel,
            'speed' => $this->speed,
            'mtu' => $this->mtu,
            'mode' => $this->mode,
            'untagged_vlan_json' => json_encode($this->untaggedVlan),
            'tagged_vlans_json' => json_encode($this->taggedVlans),
            'ip_addresses_json' => json_encode($this->ipAddresses),
            'vrf_json' => json_encode($this->vrf),
            'tags_json' => json_encode($this->tags),
            'custom_fields_json' => json_encode($this->customFields),
            'connection_json' => json_encode($this->connection),
            'cable_json' => json_encode($this->cable),
            'circuit_netbox_id' => $this->circuitNetboxId,
            'netbox_url' => $this->netboxUrl,
            'netbox_last_updated_at' => $this->netboxLastUpdatedAt,
        ];
    }

    public function sourceHash(): string
    {
        return hash('sha256', (string) json_encode($this->toRow()));
    }
}
