<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use LibreNMS\Plugins\NetBoxContext\Models\SyncRun;
use LibreNMS\Plugins\NetBoxContext\Services\StatusService;
use LibreNMS\Plugins\NetBoxContext\Support\Installation;
use Throwable;

class StatusController extends Controller
{
    public function __invoke(StatusService $status): View
    {
        // Also declared on the route; asserted here so the check survives the
        // action being reached any other way.
        $this->authorize('netbox-context.view');

        // Installing the package does not run its migrations. Say that plainly
        // rather than letting a missing table become an opaque 500.
        $missing = Installation::missingTables();
        if ($missing !== []) {
            return view('netboxcontext::admin.not-installed', ['missing' => $missing]);
        }

        try {
            return view('netboxcontext::admin.status', [
                'status' => $status->snapshot(),
                'runs' => SyncRun::query()->orderByDesc('id')->limit(20)->get(),
            ]);
        } catch (Throwable $e) {
            // A diagnostic page that itself 500s is worse than useless: it
            // hides the very information the operator came here for.
            Log::error('netbox-context: status page failed: '.$e->getMessage());

            return view('netboxcontext::admin.status-unavailable', [
                'message' => $e->getMessage(),
            ]);
        }
    }
}
