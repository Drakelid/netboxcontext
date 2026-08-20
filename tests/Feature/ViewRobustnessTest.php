<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

/**
 * Guards against the failure that took a whole LibreNMS instance down.
 *
 * LibreNMS includes every plugin's menu hook inside its global navigation
 * (resources/views/layouts/menu.blade.php), so a view of ours renders on every
 * page. Laravel's loadRoutesFrom() does nothing when the route table is
 * cached, so on an instance that has run `artisan route:cache` the plugin's
 * named routes do not exist — and a route() call in that view throws
 * RouteNotFoundException on every page load, not just on the plugin's own
 * pages. The hook's return value is only a view name, so LibreNMS's per-hook
 * try/catch never sees it.
 *
 * The rule these tests enforce: plugin views build links with url(), through
 * Support\PluginRoutes, and never with named routes.
 */
class ViewRobustnessTest extends TestCase
{
    public function test_no_view_depends_on_a_named_route(): void
    {
        $offenders = [];

        foreach ($this->viewFiles() as $file) {
            foreach (file($file) ?: [] as $number => $line) {
                // `route(` as a call, not `::route(` or `$x->route(`.
                if (preg_match('/(?<![:\w>$])route\s*\(/', $line)) {
                    $offenders[] = basename($file).':'.($number + 1).' '.trim($line);
                }
            }
        }

        $this->assertSame([], $offenders, implode("\n", array_merge(
            ['Plugin views must build links with PluginRoutes (url()), not named routes:'],
            $offenders,
        )));
    }

    public function test_the_menu_view_renders_without_the_plugins_routes_being_registered(): void
    {
        // The condition that broke production: the named routes are gone, but
        // the menu still has to render.
        $this->app['router']->getRoutes()->refreshNameLookups();

        $html = view('netboxcontext::menu')->render();

        $this->assertStringContainsString(PluginRoutes::PREFIX.'/status', $html);
        $this->assertStringContainsString('NetBox Context', $html);
    }

    public function test_the_menu_hook_touches_nothing_but_a_view_name(): void
    {
        // No database, no settings, no NetBox: whatever else is broken, the
        // global navigation must still render.
        $this->actingAs($this->user([], ['admin']));

        $result = $this->plugins->call(MenuEntryHook::class);

        $this->assertSame([['netboxcontext::menu', []]], $result);
    }

    public function test_plugin_route_urls_match_the_registered_route_paths(): void
    {
        // PluginRoutes hardcodes paths, so this asserts the two definitions
        // have not drifted apart.
        $registered = collect($this->app['router']->getRoutes()->getRoutes())
            ->map(fn ($route): string => '/'.ltrim($route->uri(), '/'))
            ->all();

        foreach ([
            PluginRoutes::status(),
            PluginRoutes::deviceMappings(),
            PluginRoutes::interfaceMappings(),
            PluginRoutes::topology(),
            PluginRoutes::settingsUpdate(),
            PluginRoutes::settingsTest(),
            PluginRoutes::tokenRemove(),
            PluginRoutes::sync(),
        ] as $url) {
            $path = (string) parse_url($url, PHP_URL_PATH);

            $this->assertContains($path, $registered, "No route is registered for $path");
        }
    }

    public function test_parameterised_urls_match_their_registered_patterns(): void
    {
        $registered = collect($this->app['router']->getRoutes()->getRoutes())
            ->map(fn ($route): string => '/'.ltrim($route->uri(), '/'))
            ->all();

        $this->assertContains(
            str_replace('/42', '/{device}', (string) parse_url(PluginRoutes::deviceMapping(42), PHP_URL_PATH)),
            $registered,
        );

        $this->assertContains(
            str_replace('/42', '/{port}', (string) parse_url(PluginRoutes::interfaceMapping(42), PHP_URL_PATH)),
            $registered,
        );
    }

    /** @return array<int, string> */
    private function viewFiles(): array
    {
        $directory = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(__DIR__.'/../../resources/views')
        );

        $files = [];
        foreach ($directory as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
