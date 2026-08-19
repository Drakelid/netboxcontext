@extends('netboxcontext::layouts.app', ['pageTitle' => 'Device mappings', 'activeTab' => 'devices'])

@section('netbox-context-content')
    <form method="get" class="form-inline" style="margin-bottom: 15px;">
        <label for="state">Show</label>
        <select class="form-control" id="state" name="state" onchange="this.form.submit()">
            <option value="">all states</option>
            @foreach(\LibreNMS\Plugins\NetBoxContext\Enums\MappingState::cases() as $case)
                <option value="{{ $case->value }}" @selected($state === $case)>{{ $case->label() }}</option>
            @endforeach
        </select>
        <noscript><button class="btn btn-default" type="submit">Filter</button></noscript>
    </form>

    @if($unmappedDevices > 0)
        <p class="text-muted">
            {{ number_format($unmappedDevices) }} LibreNMS device(s) have not been through matching yet.
            Run <code>lnms netbox-context:match</code> or wait for the next scheduled synchronisation.
        </p>
    @endif

    <table class="table table-condensed table-striped">
        <thead>
        <tr>
            <th>LibreNMS device</th>
            <th>State</th>
            <th>NetBox device</th>
            <th>Method</th>
            <th>Reason</th>
            <th style="width: 28%;">Manual mapping</th>
        </tr>
        </thead>
        <tbody>
        @forelse($mappings as $mapping)
            @php
                $device = $devices->get($mapping->device_id);
                $netbox = $mapping->netbox_device_id ? $netboxDevices->get($mapping->netbox_device_id) : null;
            @endphp
            <tr>
                <td>
                    <a href="{{ url('device/'.$mapping->device_id) }}">{{ $device?->hostname ?? ('device '.$mapping->device_id) }}</a>
                </td>
                <td>
                    <span class="label {{ $mapping->state()->badgeClass() }}">{{ $mapping->state()->label() }}</span>
                    @if($mapping->is_locked)
                        <span class="label label-info">locked</span>
                    @endif
                </td>
                <td>
                    @if($netbox)
                        @if($netbox->netbox_url)
                            <a href="{{ $netbox->netbox_url }}" rel="noopener noreferrer" target="_blank">{{ $netbox->name }}</a>
                        @else
                            {{ $netbox->name }}
                        @endif
                        @if($netbox->site_name)
                            <span class="text-muted">({{ $netbox->site_name }})</span>
                        @endif
                    @else
                        <span class="text-muted">&mdash;</span>
                    @endif
                </td>
                <td>{{ $mapping->match_method }}</td>
                <td>
                    <small>{{ $mapping->match_reason }}</small>
                    @if($mapping->candidates())
                        <ul style="margin-bottom: 0;">
                            @foreach($mapping->candidates() as $candidate)
                                <li><small>{{ $candidate['label'] }} (id {{ $candidate['id'] }})</small></li>
                            @endforeach
                        </ul>
                    @endif
                </td>
                <td>
                    @can('netbox-context.admin')
                        <form class="form-inline" method="post"
                              action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::deviceMapping((int) $mapping->device_id) }}">
                            @csrf
                            <input class="form-control input-sm" name="netbox_device_id" type="number" min="1"
                                   placeholder="NetBox device id" style="width: 140px;" required>
                            <label class="checkbox-inline"><input name="locked" type="checkbox" value="1"> lock</label>
                            <button class="btn btn-primary btn-sm" type="submit">Set</button>
                        </form>
                        @if($mapping->is_manual || $mapping->is_locked)
                            <form method="post" action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::deviceMapping((int) $mapping->device_id) }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-link btn-sm" type="submit">Clear manual mapping</button>
                            </form>
                        @endif
                    @else
                        <span class="text-muted">read only</span>
                    @endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-muted">No mappings yet.</td></tr>
        @endforelse
        </tbody>
    </table>

    {{ $mappings->links() }}
@endsection
