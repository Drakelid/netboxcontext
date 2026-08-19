<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;
use LibreNMS\Plugins\NetBoxContext\Models\SyncRun;
use LibreNMS\Plugins\NetBoxContext\Services\Context\FreshnessService;
use LibreNMS\Plugins\NetBoxContext\Support\NetBoxUrl;
use LibreNMS\Plugins\NetBoxContext\Support\Redactor;
use Throwable;

/**
 * The diagnostic snapshot behind the status page and `netbox-context:status`.
 *
 * Everything comes from local tables — counts, mapping tallies, the last run
 * of each sync. No NetBox request: the status page has to work when NetBox is
 * the thing that is broken. The NetBox version shown is the one recorded by
 * the last connection test or sync.
 */
class StatusService
{
    public function __construct(
        private readonly SettingStore $settings,
        private readonly FreshnessService $freshness,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'connection' => $this->connection(),
            'cache' => $this->cacheCounts(),
            'mappings' => $this->mappingCounts(),
            'syncs' => $this->syncs(),
        ];
    }

    /** @return array<string, mixed> */
    private function connection(): array
    {
        $url = null;
        $urlError = null;

        try {
            $url = NetBoxUrl::normalizeBase($this->settings->string('connection.url'));
        } catch (Throwable $e) {
            $urlError = $e->getMessage();
        }

        return [
            'url' => $url,
            'url_error' => $urlError,
            // Never the token itself, and never a prefix of it.
            'token' => Redactor::mask($this->settings->tokenIsConfigured() ? 'configured' : null),
            // An explicit flag: the display string above says "not configured"
            // when absent, and both forms contain the word "configured", so it
            // is not something a view can test.
            'token_configured' => $this->settings->tokenIsConfigured(),
            'token_source' => $this->settings->tokenComesFromEnvironment() ? 'environment' : 'plugin settings',
            'verify_tls' => $this->settings->bool('connection.verify_tls', true),
            'version' => $this->settings->string('netbox.version'),
            'version_checked_at' => $this->settings->string('netbox.version_checked_at'),
        ];
    }

    /** @return array<string, array{total: int, stale: int}> */
    private function cacheCounts(): array
    {
        $tables = [
            'devices' => 'netbox_context_devices',
            'interfaces' => 'netbox_context_interfaces',
            'circuits' => 'netbox_context_circuits',
        ];

        $counts = [];

        foreach ($tables as $label => $table) {
            try {
                $counts[$label] = [
                    'total' => DB::table($table)->count(),
                    'stale' => DB::table($table)->where('is_stale', true)->count(),
                ];
            } catch (QueryException) {
                $counts[$label] = ['total' => 0, 'stale' => 0];
            }
        }

        return $counts;
    }

    /** @return array<string, array<string, int>> */
    private function mappingCounts(): array
    {
        return [
            'devices' => $this->countByState('netbox_context_device_mappings'),
            'interfaces' => $this->countByState('netbox_context_interface_mappings'),
        ];
    }

    /** @return array<string, int> */
    private function countByState(string $table): array
    {
        $counts = array_fill_keys(array_map(
            static fn (MappingState $state): string => $state->value,
            MappingState::cases(),
        ), 0);

        try {
            $rows = DB::table($table)
                ->select('state', DB::raw('count(*) as total'))
                ->groupBy('state')
                ->get();
        } catch (QueryException) {
            return $counts;
        }

        foreach ($rows as $row) {
            $counts[(string) $row->state] = (int) $row->total;
        }

        return $counts;
    }

    /** @return array<string, array<string, mixed>> */
    private function syncs(): array
    {
        $syncs = [];

        foreach ([SyncType::Devices, SyncType::Interfaces, SyncType::Circuits] as $type) {
            $freshness = $this->freshness->for($type);

            try {
                $last = SyncRun::query()->ofType($type)->orderByDesc('id')->first();
            } catch (QueryException) {
                $last = null;
            }

            $syncs[$type->value] = [
                'label' => $type->label(),
                'last_success_at' => $freshness->lastSyncAt,
                'age' => $freshness->humanAge(),
                'is_stale' => $freshness->isStale,
                'last_status' => $last?->status(),
                'last_run' => $last,
            ];
        }

        return $syncs;
    }
}
