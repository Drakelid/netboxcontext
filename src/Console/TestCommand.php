<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Console;

use Illuminate\Console\Command;
use LibreNMS\Plugins\NetBoxContext\Services\Api\ConnectionTester;

class TestCommand extends Command
{
    protected $signature = 'netbox-context:test';

    protected $description = 'Test the NetBox connection, authentication and read permissions';

    public function handle(ConnectionTester $tester): int
    {
        $result = $tester->test();

        foreach ($result['checks'] as $check) {
            $mark = $check['ok'] ? '<fg=green>OK</>' : '<fg=red>FAIL</>';
            $this->line(sprintf('%-22s %s  %s', $check['label'], $mark, $check['detail']));
        }

        if ($result['latency_ms'] !== null) {
            $this->line(sprintf('%-22s %d ms', 'API latency', $result['latency_ms']));
        }

        if (! $result['ok']) {
            $this->newLine();
            $this->error('NetBox is not usable with the current configuration.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('NetBox connection is working.');

        return self::SUCCESS;
    }
}
