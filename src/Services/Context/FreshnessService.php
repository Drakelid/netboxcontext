<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Context;

use Illuminate\Database\QueryException;
use LibreNMS\Plugins\NetBoxContext\DTO\CacheFreshness;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;
use LibreNMS\Plugins\NetBoxContext\Models\SyncRun;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;

/**
 * How old the cached context is.
 *
 * Freshness is measured from the last *successful* run of the relevant sync,
 * not the last attempt: a run that failed at page 3 does not make the data any
 * newer, and telling an engineer otherwise during an incident is worse than
 * telling them nothing.
 *
 * Resolved once per request — a port page asks for this twice and a device
 * page once.
 */
class FreshnessService
{
    /** @var array<string, CacheFreshness> */
    private array $cache = [];

    public function __construct(private readonly SettingStore $settings)
    {
    }

    public function for(SyncType $type): CacheFreshness
    {
        return $this->cache[$type->value] ??= $this->resolve($type);
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    private function resolve(SyncType $type): CacheFreshness
    {
        $threshold = max(1, $this->settings->int('sync.stale_after_minutes', 60));

        try {
            $run = SyncRun::query()
                ->where(function ($query) use ($type): void {
                    // A full sync refreshes every dataset, so it counts as a
                    // successful run of the specific type too.
                    $query->where('sync_type', $type->value)->orWhere('sync_type', SyncType::Full->value);
                })
                ->successful()
                ->orderByDesc('completed_at')
                ->first();
        } catch (QueryException) {
            // Not migrated yet.
            return CacheFreshness::unknown($threshold);
        }

        if ($run === null) {
            return CacheFreshness::unknown($threshold);
        }

        return CacheFreshness::from($run->completed_at, $threshold, $run->status);
    }
}
