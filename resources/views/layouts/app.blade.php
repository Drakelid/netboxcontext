{{--
    Every plugin page extends this.

    It defers to LibreNMS's own v1 layout when that exists, so the plugin
    inherits the navigation and whichever theme the user has chosen. When it
    does not — the standalone test application — it falls back to a bare shell.
--}}
@extends(\Illuminate\Support\Facades\View::exists('layouts.librenmsv1') ? 'layouts.librenmsv1' : 'netboxcontext::layouts.standalone')

@section('title', ($pageTitle ?? 'NetBox Context') . ' - LibreNMS NetBox Context')

@section('content')
    <div class="container-fluid">
        <h2 style="margin-top: 10px;">{{ $pageTitle ?? 'NetBox Context' }}</h2>

        <ul class="nav nav-tabs" style="margin-bottom: 15px;">
            <li @class(['active' => ($activeTab ?? '') === 'status'])>
                <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::status() }}">Status</a>
            </li>
            <li @class(['active' => ($activeTab ?? '') === 'devices'])>
                <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::deviceMappings() }}">Device mappings</a>
            </li>
            <li @class(['active' => ($activeTab ?? '') === 'interfaces'])>
                <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::interfaceMappings() }}">Interface mappings</a>
            </li>
            <li @class(['active' => ($activeTab ?? '') === 'topology'])>
                <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::topology() }}">Topology</a>
            </li>
            @can('netbox-context.admin')
                <li @class(['active' => ($activeTab ?? '') === 'settings'])>
                    <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::settings() }}">Settings</a>
                </li>
            @endcan
        </ul>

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

        @yield('netbox-context-content')
    </div>
@endsection
