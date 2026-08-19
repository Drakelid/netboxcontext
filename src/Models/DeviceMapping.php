<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Models;

use Illuminate\Database\Eloquent\Model;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;

/**
 * @property int $id
 * @property int $device_id
 * @property int|null $netbox_device_id
 * @property string $state
 * @property string|null $match_method
 * @property int|null $match_confidence
 * @property bool $is_manual
 * @property bool $is_locked
 * @property string|null $match_reason
 * @property array<int, array{id: int, label: string}>|null $candidates_json
 * @property \Illuminate\Support\Carbon|null $last_verified_at
 */
class DeviceMapping extends Model
{
    protected $table = 'netbox_context_device_mappings';

    protected $guarded = [];

    protected $casts = [
        'device_id' => 'integer',
        'netbox_device_id' => 'integer',
        'match_confidence' => 'integer',
        'is_manual' => 'boolean',
        'is_locked' => 'boolean',
        'candidates_json' => 'array',
        'last_verified_at' => 'datetime',
    ];

    public function state(): MappingState
    {
        return MappingState::tryFrom($this->state) ?? MappingState::Unmatched;
    }

    /**
     * A mapping the automatic matcher must leave alone.
     *
     * Manual and locked mappings are operator decisions. The matcher may
     * re-verify them, but it may never point them somewhere else.
     */
    public function isProtected(): bool
    {
        return $this->is_manual || $this->is_locked;
    }

    /** @return array<int, array{id: int, label: string}> */
    public function candidates(): array
    {
        $candidates = $this->candidates_json;

        return is_array($candidates) ? $candidates : [];
    }
}
