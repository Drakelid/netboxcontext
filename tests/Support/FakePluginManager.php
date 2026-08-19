<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Support;

use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Stands in for LibreNMS's PluginManager in the standalone suite.
 *
 * It implements the published contract faithfully — publishing hooks, storing
 * settings, reporting enablement, and calling hooks through the container the
 * same way LibreNMS does — so tests that assert on hook output exercise the
 * same code path LibreNMS drives.
 */
class FakePluginManager implements PluginManagerInterface
{
    /** @var array<string, array<int, array{plugin: string, class: string}>> */
    public array $hooks = [];

    /** @var array<string, array<string, mixed>> */
    private array $settings = [];

    /** @var array<string, bool> */
    private array $enabled = [];

    public function publishHook(string $pluginName, string $hookType, string $implementationClass): bool
    {
        $this->hooks[$hookType][] = ['plugin' => $pluginName, 'class' => $implementationClass];

        return true;
    }

    public function hasHooks(string $hookType, array $args = [], ?string $plugin = null): bool
    {
        return ! empty($this->hooks[$hookType]);
    }

    public function call(string $hookType, array $args = [], ?string $plugin = null): array
    {
        $results = [];

        foreach ($this->hooks[$hookType] ?? [] as $hook) {
            $instance = new $hook['class'];
            $arguments = $args + [
                'pluginName' => $hook['plugin'],
                'settings' => $this->getSettings($hook['plugin']),
            ];

            if (method_exists($instance, 'authorize') && ! app()->call([$instance, 'authorize'], $arguments)) {
                continue;
            }

            $results[] = app()->call([$instance, 'handle'], $arguments);
        }

        return $results;
    }

    public function getSettings(string $pluginName): array
    {
        return $this->settings[$pluginName] ?? [];
    }

    public function setSettings(string $pluginName, array $settings): bool
    {
        $this->settings[$pluginName] = $settings;

        return true;
    }

    public function pluginExists(string $pluginName): bool
    {
        return array_key_exists($pluginName, $this->enabled);
    }

    public function pluginEnabled(string $pluginName): bool
    {
        // Mirrors LibreNMS: an unknown plugin is materialised as enabled the
        // first time it is asked about.
        return $this->enabled[$pluginName] ??= true;
    }

    public function setEnabled(string $pluginName, bool $enabled): void
    {
        $this->enabled[$pluginName] = $enabled;
    }

    public function cleanupPlugins(): void
    {
        // Nothing to clean up in the fake.
    }
}
