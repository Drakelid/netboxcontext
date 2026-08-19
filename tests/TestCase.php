<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests;

use App\Models\Device;
use App\Models\Port;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxDevice;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxInterface;
use LibreNMS\Plugins\NetBoxContext\NetBoxContextServiceProvider;
use LibreNMS\Plugins\NetBoxContext\Services\Context\FreshnessService;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Tests\Support\FakePluginManager;
use LibreNMS\Plugins\NetBoxContext\Tests\Support\TestDevicePolicy;
use LibreNMS\Plugins\NetBoxContext\Tests\Support\TestPortPolicy;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected FakePluginManager $plugins;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var FakePluginManager $plugins */
        $plugins = $this->app->make(PluginManagerInterface::class);
        $this->plugins = $plugins;

        $this->app->make(SettingStore::class)->flush();
        $this->app->make(FreshnessService::class)->reset();

        Gate::policy(Device::class, TestDevicePolicy::class);
        Gate::policy(Port::class, TestPortPolicy::class);
    }

    /** @return array<int, class-string> */
    protected function getPackageProviders($app): array
    {
        return [NetBoxContextServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');

        // The provider asks the container for LibreNMS's plugin manager during
        // boot, so the stand-in has to exist before providers boot.
        $app->singleton(PluginManagerInterface::class, FakePluginManager::class);
    }

    /**
     * LibreNMS registers a `login` route and Laravel's auth middleware
     * redirects unauthenticated requests to it. The standalone app has no such
     * route, so the redirect would raise RouteNotFoundException and mask what
     * the test is checking.
     */
    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
    }

    protected function defineDatabaseMigrations(): void
    {
        // LibreNMS's tables first: the plugin's own migrations do not depend
        // on them, but every fixture does.
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
    }

    // ---- fixtures ----

    protected function device(array $attributes = []): Device
    {
        return Device::query()->create($attributes + [
            'hostname' => 'sw01.example.net',
            'sysName' => 'sw01',
            'ip' => '10.20.40.12',
            'hardware' => 'C9300L-24P-4G',
            'serial' => 'FCW12345678',
            'os' => 'ios',
        ]);
    }

    protected function port(Device $device, array $attributes = []): Port
    {
        return Port::query()->create($attributes + [
            'device_id' => $device->device_id,
            'ifName' => 'Te1/1/1',
            'ifDescr' => 'TenGigabitEthernet1/1/1',
            'ifAlias' => 'UPLINK',
            'ifSpeed' => 10000000000,
            'ifHighSpeed' => 10000,
            'ifMtu' => 9216,
            'ifAdminStatus' => 'up',
            'ifOperStatus' => 'up',
            'deleted' => 0,
        ]);
    }

    protected function netboxDevice(array $attributes = []): NetBoxDevice
    {
        return NetBoxDevice::query()->create($attributes + [
            'netbox_device_id' => 1001,
            'name' => 'sw01.example.net',
            'name_normalized' => 'sw01.example.net',
            'short_name_normalized' => 'sw01',
            'status' => 'Active',
            'site_name' => 'Haugesund',
            'device_type' => 'C9300L-24P-4G',
            'manufacturer' => 'Cisco',
            'serial' => 'FCW12345678',
            'platform' => 'ios',
            'primary_ip4' => '10.20.40.12',
            'primary_ip4_cidr' => '10.20.40.12/24',
            'fetched_at' => now(),
        ]);
    }

    protected function netboxInterface(array $attributes = []): NetBoxInterface
    {
        return NetBoxInterface::query()->create($attributes + [
            'netbox_interface_id' => 5001,
            'netbox_device_id' => 1001,
            'name' => 'TenGigabitEthernet1/1/1',
            'name_normalized' => 'tengigabitethernet1/1/1',
            'name_canonical' => 'tengigabitethernet1/1/1',
            'description' => 'UPLINK',
            'enabled' => true,
            'speed' => 10000000000,
            'mtu' => 9216,
            'fetched_at' => now(),
        ]);
    }

    /** @param  array<int, string>  $permissions */
    protected function user(array $permissions = [], array $roles = []): User
    {
        /** @var User $user */
        $user = User::query()->create(['username' => 'operator'.random_int(1, 999999)]);

        return $user->grantPermissions($permissions)->grantRoles($roles);
    }
}
