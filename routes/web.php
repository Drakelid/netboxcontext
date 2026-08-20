<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use LibreNMS\Plugins\NetBoxContext\Http\Controllers\MappingController;
use LibreNMS\Plugins\NetBoxContext\Http\Controllers\SettingsController;
use LibreNMS\Plugins\NetBoxContext\Http\Controllers\StatusController;
use LibreNMS\Plugins\NetBoxContext\Http\Controllers\SyncController;
use LibreNMS\Plugins\NetBoxContext\Http\Controllers\TopologyController;
use LibreNMS\Plugins\NetBoxContext\Http\Middleware\EnsurePluginEnabled;
use LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes;

/*
|--------------------------------------------------------------------------
| NetBox Context routes
|--------------------------------------------------------------------------
| All of them sit behind LibreNMS's own session authentication and the `web`
| middleware group, which is what supplies CSRF protection for the POST and
| DELETE actions. Authorisation is declared here and asserted again inside each
| controller action, so a route that is reached another way is still checked.
|
| No route accepts a URL, host or endpoint: everything the HTTP client talks to
| is built from the configured base URL, which only an administrator can set.
*/

// Shared with Support\PluginRoutes, which every view uses to build links: the
// views must not depend on named routes, because a cached route table would
// make those names unresolvable and the menu hook renders on every page.
Route::middleware([EnsurePluginEnabled::class, 'web', 'auth'])
    ->prefix(PluginRoutes::PREFIX)
    ->name('netbox-context.')
    ->group(function (): void {
        Route::middleware('can:netbox-context.view')->group(function (): void {
            Route::get('status', StatusController::class)->name('status');
            Route::get('mappings/devices', [MappingController::class, 'devices'])->name('mappings.devices');
            Route::get('mappings/interfaces', [MappingController::class, 'interfaces'])->name('mappings.interfaces');
            Route::get('topology', TopologyController::class)->name('topology');
        });

        Route::middleware('can:netbox-context.admin')->group(function (): void {
            Route::get('settings', [SettingsController::class, 'show'])->name('settings');
            Route::post('settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::post('settings/test', [SettingsController::class, 'test'])->name('settings.test');
            Route::delete('settings/token', [SettingsController::class, 'removeToken'])->name('settings.token.remove');

            Route::post('sync', SyncController::class)->name('sync');

            Route::post('mappings/devices/{device}', [MappingController::class, 'storeDevice'])
                ->whereNumber('device')
                ->name('mappings.devices.store');
            Route::delete('mappings/devices/{device}', [MappingController::class, 'destroyDevice'])
                ->whereNumber('device')
                ->name('mappings.devices.destroy');

            Route::post('mappings/interfaces/{port}', [MappingController::class, 'storeInterface'])
                ->whereNumber('port')
                ->name('mappings.interfaces.store');
            Route::delete('mappings/interfaces/{port}', [MappingController::class, 'destroyInterface'])
                ->whereNumber('port')
                ->name('mappings.interfaces.destroy');
        });
    });
