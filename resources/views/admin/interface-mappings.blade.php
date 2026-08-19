@extends('netboxcontext::layouts.app', ['pageTitle' => 'Interface mappings', 'activeTab' => 'interfaces'])

@section('netbox-context-content')
    <form method="get" class="form-inline" style="margin-bottom: 15px;">
        <label for="state">Show</label>
        <select class="form-control" id="state" name="state">
            <option value="">all states</option>
            @foreach(\LibreNMS\Plugins\NetBoxContext\Enums\MappingState::cases() as $case)
                <option value="{{ $case->value }}" @selected($state === $case)>{{ $case->label() }}</option>
            @endforeach
        </select>

        <label for="device_id">LibreNMS device id</label>
        <input class="form-control" id="device_id" name="device_id" type="number" min="1" value="{{ $deviceId }}">

        <button class="btn btn-default" type="submit">Filter</button>
    </form>

    <table class="table table-condensed table-striped">
        <thead>
        <tr>
            <th>Port</th>
            <th>Device</th>
            <th>State</th>
            <th>NetBox interface</th>
            <th>Reason</th>
            <th style="width: 28%;">Manual mapping</th>
        </tr>
        </thead>
        <tbody>
        @forelse($mappings as $mapping)
            @php
                $port = $ports->get($mapping->port_id);
                $netbox = $mapping->netbox_interface_id ? $netboxInterfaces->get($mapping->netbox_interface_id) : null;
            @endphp
            <tr>
                <td>{{ $port?->ifName ?? $port?->ifDescr ?? ('port '.$mapping->port_id) }}</td>
                <td><a href="{{ url('device/'.$mapping->device_id) }}">{{ $mapping->device_id }}</a></td>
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
                    @else
                        <span class="text-muted">&mdash;</span>
                    @endif
                </td>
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
                              action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::interfaceMapping((int) $mapping->port_id) }}">
                            @csrf
                            <input class="form-control input-sm" name="netbox_interface_id" type="number" min="1"
                                   placeholder="NetBox interface id" style="width: 150px;" required>
                            <label class="checkbox-inline"><input name="locked" type="checkbox" value="1"> lock</label>
                            <button class="btn btn-primary btn-sm" type="submit">Set</button>
                        </form>
                        @if($mapping->is_manual || $mapping->is_locked)
                            <form method="post" action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::interfaceMapping((int) $mapping->port_id) }}">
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
            <tr><td colspan="6" class="text-muted">No interface mappings yet.</td></tr>
        @endforelse
        </tbody>
    </table>

    {{ $mappings->links() }}
@endsection
