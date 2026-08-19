<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Console;

use Illuminate\Console\Command;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\MatchingService;
use LibreNMS\Plugins\NetBoxContext\Support\Installation;

class MatchCommand extends Command
{
    protected $signature = 'netbox-context:match
        {--device= : Only match this LibreNMS device id}
        {--prune : Also remove mappings whose LibreNMS device or port no longer exists}';

    protected $description = 'Match LibreNMS devices and ports against the cached NetBox objects';

    public function handle(MatchingService $matching): int
    {
        // Scheduled daily, so the same rule as the sync command: a plugin
        // whose migrations have not run is a skip, not a nightly alert.
        if (Installation::missingTables() !== []) {
            $this->warn('The plugin database tables are missing. Run: php artisan migrate --force');

            return self::SUCCESS;
        }

        $device = $this->option('device');
        $stats = $matching->matchAll(is_numeric($device) ? (int) $device : null);

        $this->table(
            ['', 'Matched', 'Manual', 'Ambiguous', 'Unmatched'],
            [
                [
                    'Devices',
                    $stats['devices']['matched'],
                    $stats['devices']['manual'],
                    $stats['devices']['ambiguous'],
                    $stats['devices']['unmatched'],
                ],
                [
                    'Interfaces',
                    $stats['interfaces']['matched'],
                    $stats['interfaces']['manual'],
                    $stats['interfaces']['ambiguous'],
                    $stats['interfaces']['unmatched'],
                ],
            ],
        );

        if ($this->option('prune')) {
            $pruned = $matching->pruneOrphans();
            $this->line(sprintf(
                'Pruned %d device mapping(s) and %d interface mapping(s) with no LibreNMS object.',
                $pruned['devices'],
                $pruned['interfaces'],
            ));
        }

        return self::SUCCESS;
    }
}
