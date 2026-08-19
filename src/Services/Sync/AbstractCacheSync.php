<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Sync;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncStatus;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;
use LibreNMS\Plugins\NetBoxContext\Exceptions\NetBoxException;
use LibreNMS\Plugins\NetBoxContext\Exceptions\SyncLockedException;
use LibreNMS\Plugins\NetBoxContext\Models\SyncRun;
use LibreNMS\Plugins\NetBoxContext\Services\Api\NetBoxApiClient;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Support\Redactor;
use Throwable;

/**
 * The shape every cache synchronisation follows.
 *
 * Page in from NetBox, upsert in chunks, and only when the whole dataset was
 * traversed, reconcile what NetBox no longer has. Rows are never deleted by a
 * sync — they are flagged stale — because a mapping an operator made by hand
 * must survive a NetBox object briefly disappearing.
 *
 * Memory stays flat: a page is normalised, written and dropped. Nothing
 * accumulates across pages except integer counters.
 */
abstract class AbstractCacheSync
{
    public function __construct(
        protected readonly NetBoxApiClient $client,
        protected readonly SettingStore $settings,
    ) {
    }

    abstract protected function type(): SyncType;

    abstract protected function endpoint(): string;

    abstract protected function table(): string;

    /** Unique column the upsert keys on. */
    abstract protected function keyColumn(): string;

    /**
     * Query parameters for the list endpoint, before paging.
     *
     * @return array<string, mixed>
     */
    abstract protected function query(): array;

    /**
     * Normalise one page into rows ready for the cache table.
     *
     * @param  array<int, array<string, mixed>>  $page
     * @return array<int, array<string, mixed>>  each with a `source_hash` key
     */
    abstract protected function normalizePage(array $page): array;

    /**
     * Run the synchronisation.
     *
     * @throws SyncLockedException
     */
    public function sync(): SyncRun
    {
        $lock = new SyncLock($this->settings->int('sync.lock_minutes', 60));
        if (! $lock->acquire($this->type()->value)) {
            throw SyncLockedException::for($this->type()->value);
        }

        $startedAt = microtime(true);
        $run = SyncRun::create([
            'sync_type' => $this->type()->value,
            'status' => SyncStatus::Running->value,
            'started_at' => Carbon::now(),
        ]);

        $report = new SyncReport($this->type(), (int) $run->id);

        try {
            $this->traverse($report);
        } catch (NetBoxException $e) {
            $report->addError(Redactor::scrub($e->getMessage()));
        } catch (Throwable $e) {
            $report->addError(Redactor::scrub($e->getMessage()));
        } finally {
            if ($report->authoritative && $report->errors === []) {
                $report->stale = $this->reconcile((int) $run->id);
            }

            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $run->update($report->toRow($durationMs) + ['completed_at' => Carbon::now()]);

            $lock->release();
            $this->log($report, $durationMs);
        }

        return $run->refresh();
    }

    /** Page through NetBox and write each page as it arrives. */
    protected function traverse(SyncReport $report): void
    {
        $chunkSize = max(50, $this->settings->int('sync.chunk_size', 500));
        $buffer = [];

        foreach ($this->client->paginate($this->endpoint(), $this->query()) as $page) {
            $report->pages++;

            foreach ($this->normalizePage($page) as $row) {
                $buffer[] = $row;
                $report->requested++;

                if (count($buffer) >= $chunkSize) {
                    $this->writeChunk($buffer, $report);
                    $buffer = [];
                }
            }
        }

        if ($buffer !== []) {
            $this->writeChunk($buffer, $report);
        }

        // Reached only when pagination completed without throwing, which is
        // the sole condition under which reconciliation is safe.
        $report->authoritative = true;
    }

    /**
     * Write one chunk, skipping rows NetBox has not changed.
     *
     * Three statements per chunk regardless of chunk size: read the current
     * hashes, upsert what differs, and stamp the rest as seen.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function writeChunk(array $rows, SyncReport $report): void
    {
        $key = $this->keyColumn();
        $now = Carbon::now();

        $keys = array_column($rows, $key);
        $existing = DB::table($this->table())
            ->whereIn($key, $keys)
            ->pluck('source_hash', $key)
            ->all();

        $changed = [];
        $unchangedKeys = [];

        foreach ($rows as $row) {
            $id = $row[$key];

            if (array_key_exists($id, $existing)) {
                if ($existing[$id] === $row['source_hash']) {
                    $unchangedKeys[] = $id;
                    $report->unchanged++;

                    continue;
                }
                $report->updated++;
            } else {
                $report->created++;
            }

            $changed[] = $row + [
                'fetched_at' => $now,
                'last_seen_sync_id' => $report->runId,
                'is_stale' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($changed !== []) {
            $columns = array_keys($changed[0]);
            $update = array_values(array_diff($columns, [$key, 'created_at']));

            DB::table($this->table())->upsert($changed, [$key], $update);
        }

        if ($unchangedKeys !== []) {
            // Still touched: an unchanged object is present in NetBox, and the
            // last_seen marker is what keeps reconciliation from flagging it.
            DB::table($this->table())
                ->whereIn($key, $unchangedKeys)
                ->update([
                    'last_seen_sync_id' => $report->runId,
                    'fetched_at' => $now,
                    'is_stale' => false,
                    'updated_at' => $now,
                ]);
        }
    }

    /**
     * Flag everything this authoritative run did not see.
     *
     * Rows are kept, not deleted: an operator's manual mapping points at one,
     * and a NetBox object that reappears next run simply clears its flag.
     */
    protected function reconcile(int $runId): int
    {
        return DB::table($this->table())
            ->where(function ($query) use ($runId): void {
                $query->whereNull('last_seen_sync_id')->orWhere('last_seen_sync_id', '<', $runId);
            })
            ->where('is_stale', false)
            ->update(['is_stale' => true, 'updated_at' => Carbon::now()]);
    }

    /** One aggregate line per run. Per-object logging would be unusable here. */
    protected function log(SyncReport $report, int $durationMs): void
    {
        $message = sprintf(
            'netbox-context: %s sync %s duration=%.1fs objects=%d created=%d updated=%d unchanged=%d stale=%d errors=%d pages=%d',
            $report->type->value,
            $report->status()->value,
            $durationMs / 1000,
            $report->requested,
            $report->created,
            $report->updated,
            $report->unchanged,
            $report->stale,
            $report->failed,
            $report->pages,
        );

        if ($report->status() === SyncStatus::Success) {
            Log::info($message);

            return;
        }

        Log::warning($message.' '.($report->errorSummary() ?? ''));
    }
}
