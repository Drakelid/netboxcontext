<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Hooks;

use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;

class MenuEntry implements MenuEntryHook
{
    public function authorize(): bool
    {
        return (bool) auth()->user()?->can('netbox-context.view');
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    public function handle(string $pluginName): array
    {
        return ['netboxcontext::menu', []];
    }
}
