<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Console;

use Illuminate\Console\Command;
use LibreNMS\Plugins\NetBoxContext\Services\StatusService;

class StatusCommand extends Command
{
    protected $signature = 'netbox-context:status {--json : Emit the snapshot as JSON}';

    protected $description = 'Show NetBox Context synchronisation, cache and mapping status';

    public function handle(StatusService $status): int
    {
        $snapshot = $status->snapshot();

        if ($this->option('json')) {
            $this->line((string) json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $connection = $snapshot['connection'];
        $this->line('<comment>NetBox</comment>');
        $this->line(sprintf('  %-20s %s', 'URL', $connection['url'] ?? ('not configured — '.$connection['url_error'])));
        $this->line(sprintf('  %-20s %s (%s)', 'API token', $connection['token'], $connection['token_source']));
        $this->line(sprintf('  %-20s %s', 'Verify TLS', $connection['verify_tls'] ? 'yes' : 'NO'));
        $this->line(sprintf('  %-20s %s', 'Version', $connection['version'] ?? 'unknown (run netbox-context:test)'));

        $this->newLine();
        $this->line('<comment>Cache</comment>');
        foreach ($snapshot['cache'] as $label => $counts) {
            $this->line(sprintf('  %-20s %d (%d stale)', ucfirst($label), $counts['total'], $counts['stale']));
        }

        $this->newLine();
        $this->line('<comment>Synchronisation</comment>');
        foreach ($snapshot['syncs'] as $sync) {
            $this->line(sprintf(
                '  %-20s last success %s%s',
                $sync['label'],
                $sync['age'],
                $sync['is_stale'] ? '  <fg=yellow>[stale]</>' : '',
            ));
        }

        $this->newLine();
        $this->line('<comment>Mapping</comment>');
        foreach ($snapshot['mappings'] as $label => $states) {
            $this->line(sprintf(
                '  %-20s matched %d, manual %d, ambiguous %d, unmatched %d, stale %d',
                ucfirst($label),
                $states['matched'],
                $states['manual'],
                $states['ambiguous'],
                $states['unmatched'],
                $states['stale'],
            ));
        }

        return self::SUCCESS;
    }
}
