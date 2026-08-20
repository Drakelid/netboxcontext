<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Support;

/**
 * URLs for the plugin's own pages, built without named-route lookups.
 *
 * This exists because of a failure mode that takes the whole of LibreNMS down.
 * LibreNMS renders every plugin's menu hook inside the global navigation
 * (resources/views/layouts/menu.blade.php), so a view of ours is included on
 * *every* page. Laravel's loadRoutesFrom() is a no-op when the route table is
 * cached, so on an instance that has run `artisan route:cache` the plugin's
 * named routes do not exist — and a `route('netbox-context.status')` call in
 * that menu view throws RouteNotFoundException on every page load. LibreNMS's
 * per-hook try/catch does not help: the hook only returns a view name, and the
 * render happens later, outside the catch.
 *
 * url() cannot throw, so every link the plugin renders goes through here. The
 * prefix is defined once and shared with routes/web.php, so the two cannot
 * drift apart.
 */
final class PluginRoutes
{
    public const PREFIX = 'plugin/netbox-context';

    public static function status(): string
    {
        return self::to('status');
    }

    /** @param  array<string, string|int|null>  $query */
    public static function deviceMappings(array $query = []): string
    {
        return self::to('mappings/devices', $query);
    }

    /** @param  array<string, string|int|null>  $query */
    public static function interfaceMappings(array $query = []): string
    {
        return self::to('mappings/interfaces', $query);
    }

    /** @param  array<string, string|int|null>  $query */
    public static function topology(array $query = []): string
    {
        return self::to('topology', $query);
    }

    /** The plugin's own settings page (GET); the same path saves it (POST). */
    public static function settings(): string
    {
        return self::to('settings');
    }

    public static function settingsUpdate(): string
    {
        return self::to('settings');
    }

    public static function settingsTest(): string
    {
        return self::to('settings/test');
    }

    public static function tokenRemove(): string
    {
        return self::to('settings/token');
    }

    public static function sync(): string
    {
        return self::to('sync');
    }

    public static function deviceMapping(int $deviceId): string
    {
        return self::to('mappings/devices/'.$deviceId);
    }

    public static function interfaceMapping(int $portId): string
    {
        return self::to('mappings/interfaces/'.$portId);
    }

    /** @param  array<string, string|int|null>  $query */
    private static function to(string $path, array $query = []): string
    {
        $url = url(self::PREFIX.'/'.ltrim($path, '/'));

        $query = array_filter($query, static fn ($value): bool => $value !== null && $value !== '');

        return $query === [] ? $url : $url.'?'.http_build_query($query);
    }
}
