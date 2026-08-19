{{--
    The settings panel LibreNMS renders inside its own plugin-admin page.

    It shares the connection form with the plugin's own settings page, so
    NetBox can be connected from either place, and points at the full page for
    everything else rather than duplicating it.
--}}
<div style="margin: 15px;">
    <h4>NetBox Context</h4>

    @if(!empty($missingTables))
        <div class="alert alert-warning">
            <strong>The plugin's database tables are missing.</strong>
            Installing the package does not create them. Run
            <code>sudo -u librenms php artisan migrate --force</code> in <code>/opt/librenms</code>,
            then reload this page. Settings cannot be saved until then.
        </div>
    @endif

    @if(session('netbox-context-status'))
        <div class="alert alert-info">{{ session('netbox-context-status') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul style="margin-bottom: 0;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @include('netboxcontext::admin.partials.connection-form')

    <p>
        <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::settings() }}">
            All settings, status and mappings
        </a>
        &mdash; synchronisation intervals, matching rules, comparison options and custom fields.
    </p>
</div>
