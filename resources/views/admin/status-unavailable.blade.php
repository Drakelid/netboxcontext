@extends('netboxcontext::layouts.app', ['pageTitle' => 'NetBox Context', 'activeTab' => 'status'])

@section('netbox-context-content')
    <div class="panel panel-danger">
        <div class="panel-heading"><strong>The status page could not be built</strong></div>
        <div class="panel-body">
            <p>
                Something went wrong while collecting the plugin's status. The full stack trace is in
                <code>logs/librenms.log</code>, prefixed <code>netbox-context:</code>.
            </p>

            <p class="text-muted">Reported error:</p>
            <pre>{{ $message }}</pre>

            <p>
                The rest of LibreNMS is unaffected — the device and port panels fail closed and simply
                show no NetBox context.
            </p>
        </div>
    </div>
@endsection
