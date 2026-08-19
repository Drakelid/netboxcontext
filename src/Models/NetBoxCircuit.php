<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Models;

use Illuminate\Database\Eloquent\Model;
use LibreNMS\Plugins\NetBoxContext\Support\Speed;

/**
 * @property int $id
 * @property int $netbox_circuit_id
 * @property string|null $cid
 * @property string|null $provider
 * @property string|null $circuit_type
 * @property string|null $status
 * @property string|null $tenant_name
 * @property int|null $commit_rate
 * @property string|null $description
 * @property array<int, array<string, mixed>>|null $terminations_json
 * @property string|null $netbox_url
 * @property bool $is_stale
 */
class NetBoxCircuit extends Model
{
    protected $table = 'netbox_context_circuits';

    protected $guarded = [];

    protected $casts = [
        'netbox_circuit_id' => 'integer',
        'commit_rate' => 'integer',
        'terminations_json' => 'array',
        'netbox_last_updated_at' => 'datetime',
        'fetched_at' => 'datetime',
        'is_stale' => 'boolean',
    ];

    /** NetBox stores commit rate in kbit/s. */
    public function commitRateDisplay(): ?string
    {
        return $this->commit_rate === null
            ? null
            : Speed::format(Speed::fromNetBoxKbps($this->commit_rate));
    }
}
