@extends('netboxcontext::layouts.app', ['pageTitle' => 'NetBox Context status', 'activeTab' => 'status'])

@section('netbox-context-content')
    @if($status['connection']['url'] === null || ! $status['connection']['token_configured'])
        {{-- First thing an operator sees on a fresh install: where to connect NetBox. --}}
        <div class="alert alert-warning">
            <strong>NetBox is not connected yet.</strong>
            No context is shown on device or port pages until the URL and an API token are configured.
            @can('netbox-context.admin')
                <a class="btn btn-primary btn-sm" style="margin-left: 8px;"
                   href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::settings() }}">Connect NetBox</a>
            @else
                Ask a LibreNMS administrator to configure it.
            @endcan
        </div>
    @endif

    @include('netboxcontext::admin.partials.test-result')

    <div class="row">
        <div class="col-md-6">
            <div class="panel panel-default">
                <div class="panel-heading"><strong>NetBox</strong></div>
                <table class="table table-condensed" style="margin-bottom: 0;">
                    <tbody>
                    <tr>
                        <td style="width: 35%;">URL</td>
                        <td>
                            @if($status['connection']['url'])
                                {{ $status['connection']['url'] }}
                            @else
                                <span class="text-danger">not configured</span>
                                @if($status['connection']['url_error'])
                                    <br><small class="text-muted">{{ $status['connection']['url_error'] }}</small>
                                @endif
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td>API token</td>
                        <td>{{ $status['connection']['token'] }} <span class="text-muted">({{ $status['connection']['token_source'] }})</span></td>
                    </tr>
                    <tr>
                        <td>Verify TLS</td>
                        <td>
                            @if($status['connection']['verify_tls'])
                                Yes
                            @else
                                <span class="text-warning">No — certificate verification is disabled</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td>Version</td>
                        <td>
                            {{ $status['connection']['version'] ?? 'unknown' }}
                            @if($status['connection']['version_checked_at'])
                                <span class="text-muted">(checked {{ $status['connection']['version_checked_at'] }})</span>
                            @endif
                        </td>
                    </tr>
                    </tbody>
                </table>
            </div>

            <div class="panel panel-default">
                <div class="panel-heading"><strong>Cache</strong></div>
                <table class="table table-condensed" style="margin-bottom: 0;">
                    <thead>
                    <tr><th>Object</th><th>Cached</th><th>Stale</th></tr>
                    </thead>
                    <tbody>
                    @foreach($status['cache'] as $label => $counts)
                        <tr>
                            <td>{{ ucfirst($label) }}</td>
                            <td>{{ number_format($counts['total']) }}</td>
                            <td>{{ number_format($counts['stale']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="col-md-6">
            <div class="panel panel-default">
                <div class="panel-heading"><strong>Synchronisation</strong></div>
                <table class="table table-condensed" style="margin-bottom: 0;">
                    <thead>
                    <tr><th>Dataset</th><th>Last success</th><th>Last run</th></tr>
                    </thead>
                    <tbody>
                    @foreach($status['syncs'] as $sync)
                        <tr>
                            <td>{{ $sync['label'] }}</td>
                            <td class="{{ $sync['is_stale'] ? 'text-warning' : '' }}">
                                {{ $sync['age'] }}
                                @if($sync['is_stale']) (stale) @endif
                            </td>
                            <td class="{{ $sync['last_status']?->cssClass() }}">
                                {{ $sync['last_status']?->label() ?? 'never run' }}
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="panel panel-default">
                <div class="panel-heading"><strong>Mapping</strong></div>
                <table class="table table-condensed" style="margin-bottom: 0;">
                    <thead>
                    <tr><th></th><th>Matched</th><th>Manual</th><th>Ambiguous</th><th>Unmatched</th><th>Stale</th></tr>
                    </thead>
                    <tbody>
                    @foreach($status['mappings'] as $label => $states)
                        <tr>
                            <td>{{ ucfirst($label) }}</td>
                            <td>{{ number_format($states['matched']) }}</td>
                            <td>{{ number_format($states['manual']) }}</td>
                            <td>{{ number_format($states['ambiguous']) }}</td>
                            <td>{{ number_format($states['unmatched']) }}</td>
                            <td>{{ number_format($states['stale']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="panel panel-default">
        <div class="panel-heading"><strong>Recent synchronisation runs</strong></div>
        <table class="table table-condensed table-striped" style="margin-bottom: 0;">
            <thead>
            <tr>
                <th>Started</th>
                <th>Type</th>
                <th>Status</th>
                <th>Authoritative</th>
                <th>Objects</th>
                <th>Created</th>
                <th>Updated</th>
                <th>Unchanged</th>
                <th>Stale</th>
                <th>Failed</th>
                <th>Duration</th>
                <th>Error</th>
            </tr>
            </thead>
            <tbody>
            @forelse($runs as $run)
                <tr>
                    <td>{{ $run->started_at?->toDateTimeString() }}</td>
                    <td>{{ $run->type()->label() }}</td>
                    <td class="{{ $run->status()->cssClass() }}">{{ $run->status()->label() }}</td>
                    <td>{{ $run->authoritative ? 'yes' : 'no' }}</td>
                    <td>{{ number_format($run->objects_requested) }}</td>
                    <td>{{ number_format($run->objects_created) }}</td>
                    <td>{{ number_format($run->objects_updated) }}</td>
                    <td>{{ number_format($run->objects_unchanged) }}</td>
                    <td>{{ number_format($run->objects_stale) }}</td>
                    <td>{{ number_format($run->objects_failed) }}</td>
                    <td>{{ number_format($run->duration_ms / 1000, 1) }}s</td>
                    <td>{{ $run->error_summary }}</td>
                </tr>
            @empty
                <tr><td colspan="12" class="text-muted">No synchronisation has run yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
