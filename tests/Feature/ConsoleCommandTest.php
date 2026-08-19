<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use Illuminate\Support\Facades\Http;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncStatus;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxDevice;
use LibreNMS\Plugins\NetBoxContext\Models\SyncRun;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

class ConsoleCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->app->make(SettingStore::class);
        $settings->set('connection.url', 'https://netbox.example');
        $settings->set('connection.token', 'test-token-value');
        $settings->set('connection.retry_base_ms', 1);
    }

    public function test_the_test_command_reports_a_working_connection(): void
    {
        Http::fake(['netbox.example/*' => Http::response(['netbox-version' => '4.1.3', 'count' => 0, 'results' => []])]);

        $this->artisan('netbox-context:test')
            ->expectsOutputToContain('4.1.3')
            ->assertSuccessful();
    }

    public function test_the_test_command_fails_when_the_token_is_rejected(): void
    {
        Http::fake(['netbox.example/*' => Http::response(['detail' => 'Invalid token'], 401)]);

        $this->artisan('netbox-context:test')->assertFailed();
    }

    public function test_the_sync_command_refuses_to_run_unconfigured(): void
    {
        $settings = $this->app->make(SettingStore::class);
        $settings->forget('connection.url');
        $settings->forget('connection.token');
        config(['netbox-context.connection.url' => null, 'netbox-context.connection.token' => null]);
        $settings->flush();

        $this->artisan('netbox-context:sync')->assertFailed();
    }

    public function test_the_sync_command_syncs_devices_and_matches_them(): void
    {
        $device = $this->device(['hostname' => 'sw01.example.net']);

        Http::fake(['netbox.example/*' => Http::response(['count' => 1, 'results' => [[
            'id' => 1001,
            'name' => 'sw01.example.net',
            'status' => ['value' => 'active', 'label' => 'Active'],
            'site' => ['name' => 'Haugesund'],
            'tags' => [],
            'custom_fields' => [],
        ]]])]);

        $this->artisan('netbox-context:sync --devices')->assertSuccessful();

        $this->assertSame(1, NetBoxDevice::query()->count());
        $this->assertSame(
            1001,
            DeviceMapping::query()->where('device_id', $device->device_id)->value('netbox_device_id'),
        );
    }

    public function test_the_due_option_skips_datasets_that_are_not_due_yet(): void
    {
        SyncRun::query()->create([
            'sync_type' => SyncType::Devices->value,
            'status' => SyncStatus::Success->value,
            'started_at' => now()->subMinute(),
            'completed_at' => now()->subMinute(),
            'authoritative' => true,
        ]);

        Http::fake(['netbox.example/*' => Http::response(['count' => 0, 'results' => []])]);

        $this->artisan('netbox-context:sync --due --no-match')->assertSuccessful();

        // Devices were synced a minute ago (interval 5), interfaces never were.
        $this->assertSame(1, SyncRun::query()->where('sync_type', SyncType::Devices->value)->count());
        $this->assertSame(1, SyncRun::query()->where('sync_type', SyncType::Interfaces->value)->count());
    }

    public function test_the_match_command_reports_its_tally(): void
    {
        $this->device(['hostname' => 'sw01.example.net']);
        $this->netboxDevice(['netbox_device_id' => 1001]);

        $this->artisan('netbox-context:match')->assertSuccessful();

        $this->assertSame(1, DeviceMapping::query()->where('netbox_device_id', 1001)->count());
    }

    public function test_the_status_command_emits_machine_readable_output(): void
    {
        $this->artisan('netbox-context:status --json')->assertSuccessful();
    }

    public function test_the_status_command_never_prints_the_token(): void
    {
        $this->artisan('netbox-context:status')
            ->doesntExpectOutputToContain('test-token-value')
            ->assertSuccessful();
    }
}
