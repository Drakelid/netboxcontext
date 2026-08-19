<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $netbox_interface_id
 * @property int $netbox_device_id
 * @property string|null $name
 * @property string|null $name_normalized
 * @property string|null $name_canonical
 * @property string|null $label
 * @property string|null $description
 * @property bool|null $enabled
 * @property string|null $type
 * @property string|null $type_label
 * @property int|null $speed
 * @property int|null $mtu
 * @property string|null $mode
 * @property array<string, mixed>|null $untagged_vlan_json
 * @property array<int, array<string, mixed>>|null $tagged_vlans_json
 * @property array<int, array<string, mixed>>|null $ip_addresses_json
 * @property array<string, mixed>|null $vrf_json
 * @property array<string, mixed>|null $connection_json
 * @property array<string, mixed>|null $cable_json
 * @property int|null $circuit_netbox_id
 * @property string|null $netbox_url
 * @property \Illuminate\Support\Carbon|null $fetched_at
 * @property bool $is_stale
 */
class NetBoxInterface extends Model
{
    protected $table = 'netbox_context_interfaces';

    protected $guarded = [];

    protected $casts = [
        'netbox_interface_id' => 'integer',
        'netbox_device_id' => 'integer',
        'enabled' => 'boolean',
        'speed' => 'integer',
        'mtu' => 'integer',
        'untagged_vlan_json' => 'array',
        'tagged_vlans_json' => 'array',
        'ip_addresses_json' => 'array',
        'vrf_json' => 'array',
        'tags_json' => 'array',
        'custom_fields_json' => 'array',
        'connection_json' => 'array',
        'cable_json' => 'array',
        'circuit_netbox_id' => 'integer',
        'netbox_last_updated_at' => 'datetime',
        'fetched_at' => 'datetime',
        'is_stale' => 'boolean',
    ];

    /** @return BelongsTo<NetBoxDevice, $this> */
    public function netboxDevice(): BelongsTo
    {
        return $this->belongsTo(NetBoxDevice::class, 'netbox_device_id', 'netbox_device_id');
    }

    /** @return array<string, mixed> */
    public function customFields(): array
    {
        $fields = $this->custom_fields_json;

        return is_array($fields) ? $fields : [];
    }

    /** @return array<int, string> */
    public function taggedVlanNames(): array
    {
        $vlans = $this->tagged_vlans_json;
        if (! is_array($vlans)) {
            return [];
        }

        $names = [];
        foreach ($vlans as $vlan) {
            if (! is_array($vlan)) {
                continue;
            }
            $names[] = self::vlanLabel($vlan);
        }

        return array_values(array_filter($names));
    }

    public function untaggedVlanName(): ?string
    {
        $vlan = $this->untagged_vlan_json;

        return is_array($vlan) ? self::vlanLabel($vlan) : null;
    }

    public function vrfName(): ?string
    {
        $vrf = $this->vrf_json;
        if (! is_array($vrf)) {
            return null;
        }

        $name = $vrf['name'] ?? $vrf['display'] ?? null;

        return is_string($name) && $name !== '' ? $name : null;
    }

    /** @return array<int, string> */
    public function ipAddressList(): array
    {
        $addresses = $this->ip_addresses_json;
        if (! is_array($addresses)) {
            return [];
        }

        $list = [];
        foreach ($addresses as $address) {
            if (is_string($address)) {
                $list[] = $address;
            } elseif (is_array($address) && isset($address['address']) && is_string($address['address'])) {
                $list[] = $address['address'];
            }
        }

        return $list;
    }

    /** @param  array<string, mixed>  $vlan */
    private static function vlanLabel(array $vlan): ?string
    {
        $vid = $vlan['vid'] ?? null;
        $name = $vlan['name'] ?? $vlan['display'] ?? null;

        if (is_numeric($vid) && is_string($name) && $name !== '' && $name !== (string) $vid) {
            return $vid.' ('.$name.')';
        }

        if (is_numeric($vid)) {
            return (string) $vid;
        }

        return is_string($name) && $name !== '' ? $name : null;
    }
}
