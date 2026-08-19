<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Http\Controllers;

use Illuminate\Contracts\View\View;
use LibreNMS\Plugins\NetBoxContext\Models\SyncRun;
use LibreNMS\Plugins\NetBoxContext\Services\StatusService;

class StatusController extends Controller
{
    public function __invoke(StatusService $status): View
    {
        // Also declared on the route; asserted here so the check survives the
        // action being reached any other way.
        $this->authorize('netbox-context.view');

        return view('netboxcontext::admin.status', [
            'status' => $status->snapshot(),
            'runs' => SyncRun::query()->orderByDesc('id')->limit(20)->get(),
        ]);
    }
}
