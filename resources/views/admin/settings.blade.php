@extends('netboxcontext::layouts.app', ['pageTitle' => 'NetBox Context settings', 'activeTab' => 'settings'])

@section('netbox-context-content')
    @if(!empty($missingTables))
        <div class="alert alert-warning">
            <strong>The plugin's database tables are missing.</strong>
            Installing the package does not create them. Run
            <code>sudo -u librenms php artisan migrate --force</code> in <code>/opt/librenms</code>,
            then reload this page. Settings cannot be saved until then.
        </div>
    @endif

    @include('netboxcontext::admin.partials.connection-form')

    @if($configured)
        <div class="panel panel-default">
            <div class="panel-heading"><strong>Synchronisation</strong></div>
            <div class="panel-body">
                <p class="text-muted">
                    Synchronisation normally runs from the LibreNMS scheduler every few minutes.
                    These buttons run it now, in this request — on a large NetBox prefer the
                    command line: <code>lnms netbox-context:sync --full</code>.
                </p>

                <form method="post" style="display: inline;"
                      action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::sync() }}">
                    @csrf
                    <input name="scope" type="hidden" value="devices">
                    <button class="btn btn-default" type="submit">Sync devices now</button>
                </form>

                <form method="post" style="display: inline;"
                      action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::sync() }}">
                    @csrf
                    <input name="scope" type="hidden" value="interfaces">
                    <button class="btn btn-default" type="submit">Sync interfaces now</button>
                </form>

                <form method="post" style="display: inline;"
                      action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::settingsTest() }}">
                    @csrf
                    <button class="btn btn-default" type="submit">Test connection</button>
                </form>
            </div>
        </div>
    @endif

    <h3>Advanced</h3>
    <p class="text-muted">
        Defaults are sensible for an ISP-sized installation. Change these only when you have a reason to.
    </p>

    @include('netboxcontext::admin.partials.advanced-form')
@endsection
