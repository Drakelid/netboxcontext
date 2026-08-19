@php
    /** @var \LibreNMS\Plugins\NetBoxContext\Services\SettingStore $store */
    $test = session('netbox-context-test');

    $checkboxes = [
        'Synchronisation' => [
            'sync.enable_circuits' => 'Synchronise circuits',
            'sync.enable_ip_addresses' => 'Synchronise interface IP addresses',
        ],
        'Device matching' => [
            'matching.device.hostname' => 'Match device by hostname',
            'matching.device.primary_ip' => 'Match device by primary IP',
            'matching.device.short_hostname' => 'Allow unique short-hostname fallback',
            'matching.device.serial' => 'Allow serial-number fallback',
        ],
        'Interface matching' => [
            'matching.interface.exact_name' => 'Exact interface name',
            'matching.interface.normalized_name' => 'Vendor interface name normalisation',
        ],
        'Comparison' => [
            'comparison.compare_speed' => 'Compare speed',
            'comparison.compare_mtu' => 'Compare MTU',
            'comparison.compare_description' => 'Compare description',
            'comparison.compare_admin_state' => 'Compare administrative state',
            'comparison.description_trim' => 'Trim descriptions before comparing',
            'comparison.description_collapse_whitespace' => 'Collapse repeated whitespace',
            'comparison.description_case_insensitive' => 'Compare descriptions case-insensitively',
            'comparison.compare_device_ip' => 'Compare management IP',
            'comparison.compare_device_serial' => 'Compare serial number',
            'comparison.compare_device_model' => 'Compare hardware model',
            'comparison.compare_device_platform' => 'Compare platform',
        ],
        'Display' => [
            'display.device_panel' => 'Device context panel',
            'display.device_consistency' => 'Device consistency comparison',
            'display.interface_panel' => 'Interface context tab',
            'display.interface_comparison' => 'Interface comparison',
            'display.connections' => 'Connection information',
            'display.vlans' => 'VLAN information',
            'display.circuits' => 'Circuit information',
            'display.custom_fields' => 'Custom fields',
        ],
    ];

    $numbers = [
        'Connection' => [
            'connection.connect_timeout' => 'Connect timeout (seconds)',
            'connection.request_timeout' => 'Request timeout (seconds)',
            'connection.page_size' => 'API page size',
            'connection.retries' => 'Retry attempts',
        ],
        'Intervals' => [
            'sync.device_interval_minutes' => 'Device sync interval (minutes)',
            'sync.interface_interval_minutes' => 'Interface sync interval (minutes)',
            'sync.circuit_interval_minutes' => 'Circuit sync interval (minutes)',
            'sync.stale_after_minutes' => 'Stale threshold (minutes)',
            'sync.chunk_size' => 'Database chunk size',
            'display.max_tagged_vlans' => 'Maximum tagged VLANs shown',
        ],
    ];

    $field = fn (string $key): string => str_replace('.', '_', $key);
@endphp

<div style="margin: 15px;">
    <h4>NetBox Context</h4>

    @if(!empty($missingTables))
        <div class="alert alert-warning">
            <strong>The plugin's database tables are missing.</strong>
            Installing the package does not create them. Run
            <code>sudo -u librenms php artisan migrate --force</code> in <code>/opt/librenms</code>,
            then reload this page. Saving settings will not work until then.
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

    @if(is_array($test))
        <div class="panel panel-default">
            <div class="panel-heading"><strong>Connection test</strong></div>
            <table class="table table-condensed" style="margin-bottom: 0;">
                <tbody>
                @foreach($test['checks'] as $check)
                    <tr>
                        <td style="width: 25%;">{{ $check['label'] }}</td>
                        <td style="width: 10%;" class="{{ $check['ok'] ? 'text-success' : 'text-danger' }}">
                            {{ $check['ok'] ? 'OK' : 'FAILED' }}
                        </td>
                        <td>{{ $check['detail'] }}</td>
                    </tr>
                @endforeach
                @if($test['latency_ms'] !== null)
                    <tr><td>API latency</td><td colspan="2">{{ $test['latency_ms'] }} ms</td></tr>
                @endif
                </tbody>
            </table>
        </div>
    @endif

    <form method="post" action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::settingsUpdate() }}">
        @csrf

        <fieldset>
            <legend>NetBox connection</legend>

            <div class="form-group">
                <label for="nbc-url">NetBox URL</label>
                <input class="form-control" id="nbc-url" name="connection_url" type="text"
                       placeholder="https://netbox.example.net"
                       value="{{ $store->string('connection.url') }}">
                <span class="help-block">Only http and https are accepted. Credentials in the URL are rejected.</span>
            </div>

            <div class="form-group">
                <label for="nbc-token">API token</label>
                <input class="form-control" id="nbc-token" name="connection_token" type="password"
                       autocomplete="new-password" placeholder="leave blank to keep the current token">
                <span class="help-block">
                    Current token: {{ \LibreNMS\Plugins\NetBoxContext\Support\Redactor::mask($store->tokenIsConfigured() ? 'set' : null) }}
                    ({{ $store->tokenComesFromEnvironment() ? 'from the environment' : 'stored encrypted in the database' }}).
                    An empty field keeps the stored token; use Remove token to delete it.
                    A read-only NetBox token is sufficient.
                </span>
            </div>

            <div class="checkbox">
                <label>
                    <input name="connection_verify_tls" type="checkbox" value="1"
                           @checked($store->bool('connection.verify_tls', true))>
                    Verify TLS certificates
                </label>
                <span class="help-block text-warning">
                    Disabling certificate verification exposes the API token to anyone able to intercept the
                    connection. Leave this on unless you are knowingly testing against a self-signed NetBox.
                </span>
            </div>
        </fieldset>

        @foreach($numbers as $legend => $group)
            <fieldset>
                <legend>{{ $legend }}</legend>
                @foreach($group as $key => $label)
                    <div class="form-group">
                        <label for="nbc-{{ $field($key) }}">{{ $label }}</label>
                        <input class="form-control" id="nbc-{{ $field($key) }}" name="{{ $field($key) }}"
                               type="number" min="1" value="{{ $store->int($key, 0) }}">
                    </div>
                @endforeach
            </fieldset>
        @endforeach

        @foreach($checkboxes as $legend => $group)
            <fieldset>
                <legend>{{ $legend }}</legend>
                @foreach($group as $key => $label)
                    <div class="checkbox">
                        <label>
                            <input name="{{ $field($key) }}" type="checkbox" value="1" @checked($store->bool($key, false))>
                            {{ $label }}
                        </label>
                    </div>
                @endforeach
            </fieldset>
        @endforeach

        <fieldset>
            <legend>Custom fields</legend>
            <div class="form-group">
                <label for="nbc-device-cf">Device custom fields to display</label>
                <input class="form-control" id="nbc-device-cf" name="device_custom_fields" type="text"
                       value="{{ implode(', ', $store->array('display.device_custom_fields')) }}">
                <span class="help-block">Comma-separated NetBox custom field names. Leave empty to show every field NetBox returns.</span>
            </div>
            <div class="form-group">
                <label for="nbc-interface-cf">Interface custom fields to display</label>
                <input class="form-control" id="nbc-interface-cf" name="interface_custom_fields" type="text"
                       value="{{ implode(', ', $store->array('display.interface_custom_fields')) }}">
            </div>
        </fieldset>

        <button class="btn btn-primary" type="submit">Save settings</button>
    </form>

    <hr>

    <div class="tw:flex tw:gap-2" style="display: flex; gap: 8px; flex-wrap: wrap;">
        <form method="post" action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::settingsTest() }}">
            @csrf
            <button class="btn btn-default" type="submit">Test connection</button>
        </form>

        <form method="post" action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::sync() }}">
            @csrf
            <input name="scope" type="hidden" value="devices">
            <button class="btn btn-default" type="submit" @disabled(! $configured)>Sync devices now</button>
        </form>

        <form method="post" action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::sync() }}">
            @csrf
            <input name="scope" type="hidden" value="interfaces">
            <button class="btn btn-default" type="submit" @disabled(! $configured)>Sync interfaces now</button>
        </form>

        <form method="post" action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::tokenRemove() }}"
              onsubmit="return confirm('Remove the stored NetBox API token?');">
            @csrf
            @method('DELETE')
            <button class="btn btn-danger" type="submit" @disabled(! $store->tokenIsConfigured())>Remove token</button>
        </form>
    </div>

    <hr>

    <p>
        <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::status() }}">Status and synchronisation history</a> &middot;
        <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::deviceMappings() }}">Device mappings</a> &middot;
        <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::interfaceMappings() }}">Interface mappings</a>
    </p>
</div>
