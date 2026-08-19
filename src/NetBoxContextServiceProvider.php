<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\Plugins\Hooks\DeviceOverviewHook;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\Hooks\PortTabHook;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use LibreNMS\Plugins\NetBoxContext\Console\MatchCommand;
use LibreNMS\Plugins\NetBoxContext\Console\StatusCommand;
use LibreNMS\Plugins\NetBoxContext\Console\SyncCommand;
use LibreNMS\Plugins\NetBoxContext\Console\TestCommand;
use LibreNMS\Plugins\NetBoxContext\Contracts\DeviceContextProviderInterface;
use LibreNMS\Plugins\NetBoxContext\Contracts\InterfaceContextProviderInterface;
use LibreNMS\Plugins\NetBoxContext\Hooks\DeviceOverview;
use LibreNMS\Plugins\NetBoxContext\Hooks\MenuEntry;
use LibreNMS\Plugins\NetBoxContext\Hooks\PortTab;
use LibreNMS\Plugins\NetBoxContext\Hooks\PortTabMenu;
use LibreNMS\Plugins\NetBoxContext\Hooks\Settings;
use LibreNMS\Plugins\NetBoxContext\Services\Context\DeviceContextService;
use LibreNMS\Plugins\NetBoxContext\Services\Context\FreshnessService;
use LibreNMS\Plugins\NetBoxContext\Services\Context\InterfaceContextService;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\InterfaceNameNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;

class NetBoxContextServiceProvider extends ServiceProvider
{
    /** Must match the plugin name LibreNMS stores settings and enablement under. */
    public const PLUGIN_NAME = 'netbox-context';

    /**
     * Abilities, in the dotted form LibreNMS's own permissions use so they can
     * be granted through its role administration unchanged.
     *
     * `view` gates the plugin's own pages. The device and port panels are not
     * gated on it — they use LibreNMS's device and port policies, so an
     * ordinary user sees NetBox context exactly for the devices LibreNMS
     * already lets them see, and no others.
     */
    public const ABILITIES = [
        'netbox-context.view',
        'netbox-context.admin',
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/netbox-context.php', 'netbox-context');

        // One settings resolution and one freshness lookup per request, however
        // many services ask.
        $this->app->singleton(SettingStore::class);
        $this->app->singleton(FreshnessService::class);

        $this->app->singleton(InterfaceNameNormalizer::class, function ($app): InterfaceNameNormalizer {
            /** @var array<string, string> $overrides */
            $overrides = (array) $app->make(SettingStore::class)->array('matching.interface.abbreviations');

            return new InterfaceNameNormalizer($overrides);
        });

        $this->app->bind(DeviceContextProviderInterface::class, DeviceContextService::class);
        $this->app->bind(InterfaceContextProviderInterface::class, InterfaceContextService::class);
    }

    public function boot(PluginManagerInterface $plugins): void
    {
        $this->defineAbilities();

        $plugins->publishHook(self::PLUGIN_NAME, DeviceOverviewHook::class, DeviceOverview::class);
        $plugins->publishHook(self::PLUGIN_NAME, PortTabHook::class, PortTab::class);
        $plugins->publishHook(self::PLUGIN_NAME, SettingsHook::class, Settings::class);
        $plugins->publishHook(self::PLUGIN_NAME, MenuEntryHook::class, MenuEntry::class);

        // LibreNMS shows the port page's "Plugins" tab based on the abstract
        // hook class, but renders it from the interface. See Hooks\PortTabMenu
        // for the detail; without this the tab renders but is unreachable.
        if (class_exists(\App\Plugins\Hooks\PortTabHook::class)) {
            $plugins->publishHook(self::PLUGIN_NAME, \App\Plugins\Hooks\PortTabHook::class, PortTabMenu::class);
        }

        // Registered unconditionally: `php artisan migrate` has to work before
        // a plugin row exists, and every route carries its own authorisation,
        // so database state is never a prerequisite for booting.
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'netboxcontext');
        // LibreNMS's abstract hooks prefix their view with the plugin name, so
        // the same directory is also reachable as `netbox-context::`.
        $this->loadViewsFrom(__DIR__.'/../resources/views', self::PLUGIN_NAME);
        $this->publishes(
            [__DIR__.'/../config/netbox-context.php' => config_path('netbox-context.php')],
            'netbox-context-config',
        );

        // Registered for web requests too: the settings page runs the
        // connection test and can start a sync. Registration is lazy, so an
        // ordinary request pays nothing for it.
        $this->commands([
            TestCommand::class,
            SyncCommand::class,
            MatchCommand::class,
            StatusCommand::class,
        ]);

        $this->registerSchedule();
    }

    private function defineAbilities(): void
    {
        foreach (self::ABILITIES as $ability) {
            Gate::define($ability, function ($user) use ($ability): bool {
                try {
                    // LibreNMS administrators inherit every plugin ability,
                    // which is what the rest of LibreNMS does.
                    if (method_exists($user, 'hasRole') && $user->hasRole('admin')) {
                        return true;
                    }
                } catch (\Throwable) {
                    // Roles unavailable (fresh install, or an auth backend
                    // without them). Fall through to the explicit checks.
                }

                try {
                    if (method_exists($user, 'hasPermissionTo') && $user->hasPermissionTo($ability)) {
                        return true;
                    }

                    // Anyone LibreNMS trusts to administer plugins can
                    // administer this one.
                    return $ability === 'netbox-context.admin'
                        && method_exists($user, 'hasPermissionTo')
                        && $user->hasPermissionTo('plugin.admin');
                } catch (\Throwable) {
                    return false;
                }
            });
        }
    }

    /**
     * Scheduled synchronisation.
     *
     * One entry, ticking every five minutes and doing only what is due: the
     * per-dataset intervals are settings, and putting them in the schedule as
     * well would mean two places to change. Overlap locks expire in minutes so
     * a killed run does not freeze synchronisation until someone notices.
     */
    private function registerSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('netbox-context:sync --due')
                ->everyFiveMinutes()
                ->withoutOverlapping(10);

            // Mappings for devices and ports that LibreNMS has since deleted.
            $schedule->command('netbox-context:match --prune')
                ->dailyAt('03:20')
                ->withoutOverlapping(30);
        });
    }
}
