<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * The "synchronise now" button.
 *
 * Runs the same command the scheduler runs, so there is one code path and one
 * lock. A full sync of a large NetBox takes minutes, which is longer than a
 * web request should live, so the request only starts it when the operator
 * asks for a bounded scope; the interval-driven schedule remains the normal
 * way it happens.
 */
class SyncController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $this->authorize('netbox-context.admin');

        $scope = (string) $request->input('scope', 'devices');

        // Flags are passed only when set: Artisan treats a value-less option
        // as present whatever value it is given, so `--no-match => false`
        // would still skip matching.
        $options = match ($scope) {
            'interfaces' => ['--interfaces' => true],
            'circuits' => ['--circuits' => true, '--no-match' => true],
            default => ['--devices' => true],
        };

        Log::info('netbox-context: sync requested from the UI ('.$scope.') by '
            .(string) (auth()->user()?->username ?? 'unknown'));

        Artisan::call('netbox-context:sync', $options);

        return back()->with('netbox-context-status', trim(Artisan::output()) ?: 'Synchronisation finished.');
    }
}
