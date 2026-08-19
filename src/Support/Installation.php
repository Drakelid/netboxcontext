<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Support;

use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Whether the plugin's own schema is present.
 *
 * `lnms plugin:add` installs the package but does not run migrations, so an
 * operator who follows the Composer step and stops has a plugin whose tables
 * do not exist. Every query path that a page depends on checks this first and
 * says what to run, instead of letting a QueryException become a 500 that
 * reads "Whoops, looks like something went wrong".
 */
final class Installation
{
    /** Every table the plugin's migrations create. */
    public const TABLES = [
        'netbox_context_devices',
        'netbox_context_interfaces',
        'netbox_context_circuits',
        'netbox_context_device_mappings',
        'netbox_context_interface_mappings',
        'netbox_context_sync_runs',
        'netbox_context_settings',
    ];

    /**
     * Tables the migrations should have created but which are absent.
     *
     * A database that cannot be reached at all reports every table missing,
     * which is the right answer for the caller: do not query.
     *
     * @return array<int, string>
     */
    public static function missingTables(): array
    {
        $missing = [];

        foreach (self::TABLES as $table) {
            try {
                if (! Schema::hasTable($table)) {
                    $missing[] = $table;
                }
            } catch (Throwable) {
                $missing[] = $table;
            }
        }

        return $missing;
    }

    public static function isInstalled(): bool
    {
        return self::missingTables() === [];
    }
}
