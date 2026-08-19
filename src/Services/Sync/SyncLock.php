<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Sync;

use BadMethodCallException;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * Keeps two synchronisations of the same kind from racing.
 *
 * A full sync started by cron while an operator runs one by hand would double
 * the API load and interleave two sets of "last seen" markers, which is
 * exactly the condition that makes reconciliation unsafe.
 *
 * The lock always carries an expiry, so a killed process releases it without
 * anyone having to notice. Cache stores that cannot do atomic locks (rare, but
 * a misconfigured LibreNMS can get there) degrade to running unlocked rather
 * than refusing to sync at all — the sync run row still records what happened.
 */
class SyncLock
{
    private ?Lock $lock = null;

    public function __construct(private readonly int $ttlMinutes = 60)
    {
    }

    public function name(string $type): string
    {
        return 'netbox-context:sync:'.$type;
    }

    /** True when the caller now owns the lock (or locking is unavailable). */
    public function acquire(string $type): bool
    {
        try {
            $this->lock = Cache::lock($this->name($type), max(60, $this->ttlMinutes * 60));

            return $this->lock->get();
        } catch (BadMethodCallException) {
            $this->lock = null;

            return true;
        }
    }

    public function release(): void
    {
        $this->lock?->forceRelease();
        $this->lock = null;
    }
}
