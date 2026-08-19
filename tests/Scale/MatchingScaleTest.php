<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Scale;

use Illuminate\Support\Facades\DB;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\Services\Context\DeviceContextService;
use LibreNMS\Plugins\NetBoxContext\Services\Context\InterfaceContextService;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\MatchingService;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

/**
 * Shape-of-the-algorithm checks, not a benchmark.
 *
 * The installations this plugin targets hold thousands of devices and hundreds
 * of thousands of interfaces. Two properties have to hold there:
 *
 *   - matching is linear in ports, not quadratic. A per-device hash index
 *     makes it so; a nested scan would not, and would show up here as a
 *     runtime that grows with the square of the port count.
 *   - rendering a device or port page is a handful of indexed queries and
 *     never an N+1 pattern, whatever the size of the cache.
 *
 * Excluded from the default run — see phpunit.xml — because building the
 * fixtures takes minutes.
 */
class MatchingScaleTest extends TestCase
{
    private const DEVICES = 200;

    private const PORTS_PER_DEVICE = 96;

    public function test_matching_scales_linearly_with_port_count(): void
    {
        $this->seed(self::DEVICES, self::PORTS_PER_DEVICE);

        $started = microtime(true);
        $stats = $this->app->make(MatchingService::class)->matchAll();
        $elapsed = microtime(true) - $started;

        $this->assertSame(self::DEVICES, $stats['devices']['matched']);
        $this->assertSame(self::DEVICES * self::PORTS_PER_DEVICE, $stats['interfaces']['matched']);

        $ports = self::DEVICES * self::PORTS_PER_DEVICE;
        fwrite(STDERR, sprintf(
            "\nmatched %d devices and %d interfaces in %.1fs (%.0f interfaces/s)\n",
            self::DEVICES,
            $ports,
            $elapsed,
            $ports / max($elapsed, 0.001),
        ));

        // Deliberately loose: this fails on an accidental quadratic, not on a
        // slow CI runner.
        $this->assertLessThan(120, $elapsed);
    }

    public function test_rendering_a_device_panel_is_a_handful_of_queries(): void
    {
        $this->seed(20, 24);
        $this->app->make(MatchingService::class)->matchAll();

        $device = \App\Models\Device::query()->firstOrFail();

        $queries = $this->countQueries(function () use ($device): void {
            $this->app->make(DeviceContextService::class)->forDevice($device);
        });

        $this->assertLessThanOrEqual(4, $queries, 'device context should not grow queries with cache size');
    }

    public function test_rendering_a_port_panel_is_a_handful_of_queries(): void
    {
        $this->seed(20, 24);
        $this->app->make(MatchingService::class)->matchAll();

        $port = \App\Models\Port::query()->firstOrFail();

        $queries = $this->countQueries(function () use ($port): void {
            $this->app->make(InterfaceContextService::class)->forPort($port);
        });

        $this->assertLessThanOrEqual(6, $queries, 'port context should not grow queries with cache size');
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $callback();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    private function seed(int $devices, int $portsPerDevice): void
    {
        $now = now();

        for ($d = 1; $d <= $devices; $d++) {
            $hostname = "sw$d.example.net";

            DB::table('devices')->insert([
                'device_id' => $d,
                'hostname' => $hostname,
                'sysName' => "sw$d",
                'ip' => '10.0.'.intdiv($d, 250).'.'.($d % 250),
                'hardware' => 'C9300L-24P-4G',
                'serial' => "SER$d",
                'os' => 'ios',
            ]);

            DB::table('netbox_context_devices')->insert([
                'netbox_device_id' => $d,
                'name' => $hostname,
                'name_normalized' => $hostname,
                'short_name_normalized' => "sw$d",
                'site_name' => 'Site '.($d % 20),
                'device_type' => 'C9300L-24P-4G',
                'fetched_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $ports = [];
            $interfaces = [];

            for ($p = 1; $p <= $portsPerDevice; $p++) {
                $id = ($d - 1) * $portsPerDevice + $p;
                $name = "Te1/0/$p";

                $ports[] = [
                    'port_id' => $id,
                    'device_id' => $d,
                    'ifName' => $name,
                    'ifDescr' => "TenGigabitEthernet1/0/$p",
                    'ifAlias' => 'link',
                    'ifSpeed' => 10000000000,
                    'ifHighSpeed' => 10000,
                    'ifMtu' => 9216,
                    'ifAdminStatus' => 'up',
                    'ifOperStatus' => 'up',
                    'deleted' => 0,
                ];

                $interfaces[] = [
                    'netbox_interface_id' => $id,
                    'netbox_device_id' => $d,
                    'name' => $name,
                    'name_normalized' => strtolower($name),
                    'name_canonical' => "tengigabitethernet1/0/$p",
                    'description' => 'link',
                    'enabled' => true,
                    'speed' => 10000000000,
                    'mtu' => 9216,
                    'fetched_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($ports, 200) as $chunk) {
                DB::table('ports')->insert($chunk);
            }

            foreach (array_chunk($interfaces, 200) as $chunk) {
                DB::table('netbox_context_interfaces')->insert($chunk);
            }
        }

        $this->assertSame($devices, DB::table('devices')->count());
        $this->assertSame(0, DeviceMapping::query()->count());
        $this->assertSame(0, InterfaceMapping::query()->count());
    }
}
