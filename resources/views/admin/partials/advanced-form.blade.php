{{--
    Everything except the connection itself: intervals, matching, comparison,
    display and custom fields.

    Every checkbox is preceded by a hidden 0 so an unchecked box still posts,
    which is what lets the controller write only the settings this form
    actually carries. Without that, saving this form and saving the connection
    form would each silently reset the other's checkboxes.
--}}
@php
    /** @var \LibreNMS\Plugins\NetBoxContext\Services\SettingStore $store */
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
            'display.topology_drift' => 'Topology comparison',
        ],
    ];

    $numbers = [
        'Timeouts and paging' => [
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
            'display.max_connections' => 'Maximum connections shown',
        ],
    ];

    $field = fn (string $key): string => str_replace('.', '_', $key);
@endphp

<form method="post" action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::settingsUpdate() }}">
    @csrf

    @foreach($numbers as $legend => $group)
        <div class="panel panel-default">
            <div class="panel-heading"><strong>{{ $legend }}</strong></div>
            <div class="panel-body">
                @foreach($group as $key => $label)
                    <div class="form-group">
                        <label for="nbc-{{ $field($key) }}">{{ $label }}</label>
                        <input class="form-control" id="nbc-{{ $field($key) }}" name="{{ $field($key) }}"
                               type="number" min="1" value="{{ $store->int($key, 0) }}">
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach

    @foreach($checkboxes as $legend => $group)
        <div class="panel panel-default">
            <div class="panel-heading"><strong>{{ $legend }}</strong></div>
            <div class="panel-body">
                @foreach($group as $key => $label)
                    <div class="checkbox">
                        <label>
                            <input name="{{ $field($key) }}" type="hidden" value="0">
                            <input name="{{ $field($key) }}" type="checkbox" value="1"
                                   @checked($store->bool($key, false))>
                            {{ $label }}
                        </label>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach

    <div class="panel panel-default">
        <div class="panel-heading"><strong>Custom fields</strong></div>
        <div class="panel-body">
            <div class="form-group">
                <label for="nbc-device-cf">Device custom fields to display</label>
                <input class="form-control" id="nbc-device-cf" name="device_custom_fields" type="text"
                       value="{{ implode(', ', $store->array('display.device_custom_fields')) }}">
                <span class="help-block">
                    Comma-separated NetBox custom field names. Leave empty to show every field NetBox returns.
                </span>
            </div>
            <div class="form-group">
                <label for="nbc-interface-cf">Interface custom fields to display</label>
                <input class="form-control" id="nbc-interface-cf" name="interface_custom_fields" type="text"
                       value="{{ implode(', ', $store->array('display.interface_custom_fields')) }}">
            </div>
        </div>
    </div>

    <button class="btn btn-primary" type="submit">Save settings</button>
</form>
