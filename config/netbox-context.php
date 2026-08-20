<?php

declare(strict_types=1);

/**
 * LibreNMS NetBox Context configuration.
 *
 * Every value here is a default. Anything an operator can reasonably change at
 * runtime is also stored in the plugin's own settings table and takes
 * precedence — see Services\SettingStore. The environment variables are the
 * preferred place for the URL and the API token, because they never touch the
 * database and survive a database restore into a different environment.
 */
return [
    'connection' => [
        'url' => env('NETBOX_CONTEXT_URL'),
        'token' => env('NETBOX_CONTEXT_API_TOKEN'),
        'verify_tls' => env('NETBOX_CONTEXT_VERIFY_TLS', true),
        'connect_timeout' => (int) env('NETBOX_CONTEXT_CONNECT_TIMEOUT', 5),
        'request_timeout' => (int) env('NETBOX_CONTEXT_REQUEST_TIMEOUT', 30),
        'max_redirects' => 3,
        'retries' => 3,
        'retry_base_ms' => 250,
        'page_size' => 250,
    ],

    'sync' => [
        'device_interval_minutes' => 5,
        'interface_interval_minutes' => 15,
        'circuit_interval_minutes' => 30,
        'chunk_size' => 500,
        'lock_minutes' => 60,
        // Objects older than this are shown as stale in the UI.
        'stale_after_minutes' => 60,
        // Optional NetBox-side filters, e.g. ['site' => ['oslo', 'bergen']].
        'device_filters' => [],
        'interface_filters' => [],
        'enable_circuits' => true,
        'enable_connections' => true,
        // Second paged pass over /api/ipam/ip-addresses/ during interface sync.
        'enable_ip_addresses' => true,
    ],

    'matching' => [
        'device' => [
            'hostname' => true,
            'primary_ip' => true,
            'short_hostname' => true,
            'serial' => false,
        ],
        'interface' => [
            'exact_name' => true,
            'normalized_name' => true,
        ],
        'confidence' => [
            'manual' => 100,
            'persisted' => 100,
            'exact_hostname' => 95,
            'primary_ip' => 90,
            'short_hostname' => 80,
            'serial' => 75,
            'exact_name' => 95,
            'normalized_name' => 85,
        ],
    ],

    'comparison' => [
        'description_trim' => true,
        'description_collapse_whitespace' => true,
        'description_case_insensitive' => false,
        'compare_speed' => true,
        'compare_mtu' => true,
        'compare_description' => true,
        'compare_admin_state' => true,
        'compare_device_serial' => true,
        'compare_device_model' => true,
        'compare_device_platform' => true,
        'compare_device_ip' => true,
    ],

    'display' => [
        'device_panel' => true,
        'device_consistency' => true,
        'interface_panel' => true,
        'interface_comparison' => true,
        'connections' => true,
        'vlans' => true,
        'circuits' => true,
        'custom_fields' => true,
        // NetBox cabling against LibreNMS's discovered LLDP/CDP neighbours.
        'topology_drift' => true,
        // Empty means "show every custom field NetBox returned".
        'device_custom_fields' => [],
        'interface_custom_fields' => [],
        'max_tagged_vlans' => 40,
        // A chassis switch has more cabled ports than belong on an overview
        // panel; the list says so when it stops.
        'max_connections' => 100,
    ],
];
