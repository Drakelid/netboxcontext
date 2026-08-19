@extends('netboxcontext::layouts.app', ['pageTitle' => 'NetBox Context', 'activeTab' => ''])

@section('netbox-context-content')
    <div class="panel panel-warning">
        <div class="panel-heading"><strong>The plugin's database tables are missing</strong></div>
        <div class="panel-body">
            <p>
                The package is installed, but its migrations have not run yet — installing a plugin
                with Composer does not create its tables.
            </p>

            <p>Run this on the LibreNMS host, as the <code>librenms</code> user:</p>

            <pre>cd /opt/librenms
sudo -u librenms php artisan migrate --force</pre>

            <p>Then reload this page.</p>

            <p class="text-muted">Missing tables:</p>
            <ul class="text-muted">
                @foreach($missing as $table)
                    <li><code>{{ $table }}</code></li>
                @endforeach
            </ul>

            <p class="text-muted">
                If the list above contains every table the plugin owns, and the migration has been run,
                then the database itself is unreachable — check <code>logs/librenms.log</code>.
            </p>
        </div>
    </div>
@endsection
