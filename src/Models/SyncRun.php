<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncStatus;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;

/**
 * @property int $id
 * @property string $sync_type
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $started_at
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property int $objects_requested
 * @property int $objects_updated
 * @property int $objects_unchanged
 * @property int $objects_created
 * @property int $objects_stale
 * @property int $objects_failed
 * @property int $pages_fetched
 * @property int $duration_ms
 * @property bool $authoritative
 * @property string|null $error_summary
 */
class SyncRun extends Model
{
    protected $table = 'netbox_context_sync_runs';

    protected $guarded = [];

    protected $casts = [
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'authoritative' => 'boolean',
        'objects_requested' => 'integer',
        'objects_updated' => 'integer',
        'objects_unchanged' => 'integer',
        'objects_created' => 'integer',
        'objects_stale' => 'integer',
        'objects_failed' => 'integer',
        'pages_fetched' => 'integer',
        'duration_ms' => 'integer',
    ];

    public function type(): SyncType
    {
        return SyncType::tryFrom($this->sync_type) ?? SyncType::Full;
    }

    public function status(): SyncStatus
    {
        return SyncStatus::tryFrom($this->status) ?? SyncStatus::Failed;
    }

    /**
     * The last run of a type that actually finished, whatever its outcome.
     * Freshness is reported from the last *successful* one; this scope is for
     * the status page, which shows failures too.
     *
     * @param  Builder<SyncRun>  $query
     */
    public function scopeOfType(Builder $query, SyncType $type): void
    {
        $query->where('sync_type', $type->value);
    }

    /** @param  Builder<SyncRun>  $query */
    public function scopeSuccessful(Builder $query): void
    {
        $query->where('status', SyncStatus::Success->value);
    }
}
