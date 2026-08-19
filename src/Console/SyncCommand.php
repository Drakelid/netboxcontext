<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Console;

use Illuminate\Console\Command;
use LibreNMS\Plugins\NetBoxContext\Exceptions\SyncLockedException;
use LibreNMS\Plugins\NetBoxContext\Models\SyncRun;
use LibreNMS\Plugins\NetBoxContext\Services\Api\NetBoxApiClient;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\MatchingService;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Services\Sync\CircuitSyncService;
use LibreNMS\Plugins\NetBoxContext\Services\Sync\DeviceSyncService;
use LibreNMS\Plugins\NetBoxContext\Services\Sync\InterfaceSyncService;
use LibreNMS\Plugins\NetBoxContext\Support\Installation;

/**
 * The synchronisation entry point for cron, the LibreNMS scheduler and
 * operators.
 *
 * `--due` is what the scheduler uses: it runs only the datasets whose interval
 * has elapsed, so the schedule can tick every minute without hammering NetBox.
 */
class SyncCommand extends Command
{
    protected $signature = 'netbox-context:sync
        {--devices : Synchronise NetBox devices}
        {--interfaces : Synchronise NetBox interfaces, cabling and addresses}
        {--circuits : Synchronise NetBox circuits}
        {--full : Synchronise everything}
        {--due : Only synchronise datasets whose interval has elapsed}
        {--no-match : Skip the matching pass that normally follows a sync}';

    protected $description = 'Synchronise the local NetBox cache';

    public function handle(
        SettingStore $settings,
        NetBoxApiClient $client,
        DeviceSyncService $devices,
        InterfaceSyncService $interfaces,
        CircuitSyncService $circuits,
        MatchingService $matching,
    ): int {
        // Nothing to do is not a failure. This command runs from the
        // scheduler every few minutes, and a non-zero exit makes Laravel log a
        // CRITICAL each time — so an operator who has installed the plugin but
        // not configured it yet would get an alert storm about a state they
        // are in the middle of fixing. `netbox-context:test` is the command
        // that reports configuration problems with an exit code.
        $missing = Installation::missingTables();
        if ($missing !== []) {
            $this->warn('The plugin database tables are missing. Run: php artisan migrate --force');

            return self::SUCCESS;
        }

        if (! $client->isConfigured()) {
            $this->line('NetBox is not configured yet; nothing to synchronise. Set the URL and API token, then run netbox-context:test.');

            return self::SUCCESS;
        }

        $selected = $this->selection($settings, [
            'devices' => $devices,
            'interfaces' => $interfaces,
            'circuits' => $circuits,
        ]);
        if ($selected === []) {
            $this->info('Nothing to do.');

            return self::SUCCESS;
        }

        $failed = false;

        foreach ($selected as $type => $service) {
            /** @var DeviceSyncService|InterfaceSyncService|CircuitSyncService $service */
            try {
                $run = $service->sync();
                $this->report($type, $run);

                if ($run->status()->value !== 'success') {
                    $failed = true;
                }
            } catch (SyncLockedException $e) {
                // Not an error: the scheduler overlapping with a manual run is
                // exactly what the lock is for.
                $this->warn($e->getMessage());
            }
        }

        if (! $this->option('no-match')) {
            $stats = $matching->matchAll();
            $this->line(sprintf(
                'Matching: devices matched=%d ambiguous=%d unmatched=%d | interfaces matched=%d ambiguous=%d unmatched=%d',
                $stats['devices']['matched'] + $stats['devices']['manual'],
                $stats['devices']['ambiguous'],
                $stats['devices']['unmatched'],
                $stats['interfaces']['matched'] + $stats['interfaces']['manual'],
                $stats['interfaces']['ambiguous'],
                $stats['interfaces']['unmatched'],
            ));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  array<string, object>  $all
     * @return array<string, object>
     */
    private function selection(SettingStore $settings, array $all): array
    {
        if ($this->option('due')) {
            return $this->due($settings, $all);
        }

        if ($this->option('full')) {
            return $settings->bool('sync.enable_circuits', true)
                ? $all
                : array_diff_key($all, ['circuits' => true]);
        }

        $selected = [];

        foreach (['devices', 'interfaces', 'circuits'] as $type) {
            if ($this->option($type)) {
                $selected[$type] = $all[$type];
            }
        }

        // No flags at all means devices and interfaces, which is what an
        // operator running the command by hand almost always wants.
        return $selected === [] ? array_diff_key($all, ['circuits' => true]) : $selected;
    }

    /**
     * @param  array<string, object>  $all
     * @return array<string, object>
     */
    private function due(SettingStore $settings, array $all): array
    {
        $intervals = [
            'devices' => $settings->int('sync.device_interval_minutes', 5),
            'interfaces' => $settings->int('sync.interface_interval_minutes', 15),
            'circuits' => $settings->int('sync.circuit_interval_minutes', 30),
        ];

        $due = [];

        foreach ($intervals as $type => $minutes) {
            if ($type === 'circuits' && ! $settings->bool('sync.enable_circuits', true)) {
                continue;
            }

            $last = SyncRun::query()
                ->where('sync_type', $type)
                ->successful()
                ->orderByDesc('completed_at')
                ->value('completed_at');

            if ($last === null || $last->diffInMinutes(now(), absolute: true) >= max(1, $minutes)) {
                $due[$type] = $all[$type];
            }
        }

        return $due;
    }

    private function report(string $type, SyncRun $run): void
    {
        $line = sprintf(
            '%-11s %-8s objects=%d created=%d updated=%d unchanged=%d stale=%d failed=%d in %.1fs',
            $type,
            $run->status,
            $run->objects_requested,
            $run->objects_created,
            $run->objects_updated,
            $run->objects_unchanged,
            $run->objects_stale,
            $run->objects_failed,
            $run->duration_ms / 1000,
        );

        $run->status()->value === 'success' ? $this->info($line) : $this->warn($line);

        if ($run->error_summary !== null) {
            $this->warn('  '.$run->error_summary);
        }
    }
}
