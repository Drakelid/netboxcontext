<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

abstract class Controller extends BaseController
{
    use AuthorizesRequests;
    use ValidatesRequests;

    /**
     * Page size, clamped. Without the ceiling `?per_page=1000000` is a
     * one-request denial of service against a table with 250,000 rows in it.
     */
    protected function perPage(Request $request): int
    {
        $requested = (int) $request->query('per_page', '50');

        return max(10, min(200, $requested ?: 50));
    }

    /** A trimmed filter value, or null when absent or blank. */
    protected function filter(Request $request, string $key): ?string
    {
        $value = $request->query($key);
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
