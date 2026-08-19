<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Sync;

use LibreNMS\Plugins\NetBoxContext\Enums\SyncStatus;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;

/**
 * Mutable tally for one synchronisation, flushed to the sync_runs row at the
 * end and logged as a single aggregate line.
 *
 * `authoritative` is the important field: it records whether the run actually
 * traversed the whole dataset. Only then may objects NetBox did not return be
 * marked stale — a run that died on page 37 of 50 knows nothing about pages
 * 38 to 50.
 */
class SyncReport
{
    public int $requested = 0;

    public int $created = 0;

    public int $updated = 0;

    public int $unchanged = 0;

    public int $stale = 0;

    public int $failed = 0;

    public int $pages = 0;

    public bool $authoritative = false;

    /** @var array<int, string> */
    public array $errors = [];

    public function __construct(public readonly SyncType $type, public readonly int $runId)
    {
    }

    public function addError(string $message): void
    {
        // Keep the tally bounded: a NetBox that fails every page must not
        // produce a megabyte of error text.
        if (count($this->errors) < 10) {
            $this->errors[] = $message;
        }

        $this->failed++;
    }

    public function status(): SyncStatus
    {
        if ($this->authoritative && $this->errors === []) {
            return SyncStatus::Success;
        }

        // Something came back, but not everything: keep the data, refuse to
        // reconcile against it.
        if ($this->requested > 0) {
            return SyncStatus::Partial;
        }

        return SyncStatus::Failed;
    }

    public function errorSummary(): ?string
    {
        return $this->errors === [] ? null : mb_substr(implode(' | ', $this->errors), 0, 1000);
    }

    /** @return array<string, int|bool|string|null> */
    public function toRow(int $durationMs): array
    {
        return [
            'status' => $this->status()->value,
            'objects_requested' => $this->requested,
            'objects_created' => $this->created,
            'objects_updated' => $this->updated,
            'objects_unchanged' => $this->unchanged,
            'objects_stale' => $this->stale,
            'objects_failed' => $this->failed,
            'pages_fetched' => $this->pages,
            'duration_ms' => $durationMs,
            'authoritative' => $this->authoritative,
            'error_summary' => $this->errorSummary(),
        ];
    }
}
