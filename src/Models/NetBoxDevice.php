<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $netbox_device_id
 * @property string|null $name
 * @property string|null $name_normalized
 * @property string|null $short_name_normalized
 * @property string|null $display_name
 * @property string|null $status
 * @property string|null $role_name
 * @property string|null $site_name
 * @property string|null $location_name
 * @property string|null $tenant_name
 * @property string|null $manufacturer
 * @property string|null $device_type
 * @property string|null $platform
 * @property string|null $serial
 * @property string|null $asset_tag
 * @property string|null $rack_name
 * @property string|null $rack_position
 * @property string|null $primary_ip4
 * @property string|null $primary_ip6
 * @property string|null $primary_ip4_cidr
 * @property string|null $primary_ip6_cidr
 * @property string|null $oob_ip
 * @property array<int, string>|null $tags_json
 * @property array<string, mixed>|null $custom_fields_json
 * @property string|null $netbox_url
 * @property \Illuminate\Support\Carbon|null $fetched_at
 * @property bool $is_stale
 */
class NetBoxDevice extends Model
{
    protected $table = 'netbox_context_devices';

    protected $guarded = [];

    protected $casts = [
        'netbox_device_id' => 'integer',
        'tags_json' => 'array',
        'custom_fields_json' => 'array',
        'netbox_last_updated_at' => 'datetime',
        'fetched_at' => 'datetime',
        'is_stale' => 'boolean',
    ];

    /** @return array<int, string> */
    public function tags(): array
    {
        $tags = $this->tags_json;

        return is_array($tags) ? array_values(array_filter($tags, 'is_string')) : [];
    }

    /** @return array<string, mixed> */
    public function customFields(): array
    {
        $fields = $this->custom_fields_json;

        return is_array($fields) ? $fields : [];
    }

    /** Rack and position as one line, or just the rack when U is unknown. */
    public function rackDisplay(): ?string
    {
        if ($this->rack_name === null || $this->rack_name === '') {
            return null;
        }

        return $this->rack_position === null || $this->rack_position === ''
            ? $this->rack_name
            : $this->rack_name.' / '.$this->rack_position;
    }
}
