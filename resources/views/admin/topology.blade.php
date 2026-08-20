@extends('netboxcontext::layouts.app', ['pageTitle' => 'Topology', 'activeTab' => 'topology'])

@section('netbox-context-content')
    <p class="text-muted">
        The cabling NetBox documents, against the neighbours LibreNMS discovered over LLDP or CDP.
        Only matched devices appear: an unmatched device has no NetBox side to compare against.
    </p>

    <form method="get" class="form-inline" style="margin-bottom: 15px;">
        <label for="state" class="control-label">Show</label>
        <select id="state" name="state" class="form-control" onchange="this.form.submit()">
            <option value="">Findings only</option>
            @foreach($states as $option)
                <option value="{{ $option->value }}" @selected($state === $option)>{{ $option->label() }}</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="btn btn-default">Apply</button></noscript>
    </form>

    @php
        // Devices whose report has nothing to show under the current filter are
        // omitted entirely: a page of "no findings" rows hides the real ones.
        $visible = $mappings->filter(function ($mapping) use ($reports, $state) {
            $report = $reports[(int) $mapping->device_id] ?? null;

            return $report !== null && $report->available && $report->findingsFor($state) !== [];
        });
    @endphp

    @if($visible->isEmpty())
        <div class="alert alert-info">
            @if($state)
                No <strong>{{ strtolower($state->label()) }}</strong> findings on this page of devices.
            @else
                No topology findings on this page of devices &mdash; NetBox and LibreNMS agree
                everywhere they could be compared.
            @endif
            @if($mappings->hasPages())
                Other pages may still have findings.
            @endif
        </div>
    @else
        @foreach($visible as $mapping)
            @php
                $deviceId = (int) $mapping->device_id;
                $device = $devices[$deviceId] ?? null;
                $report = $reports[$deviceId];
            @endphp

            <div class="panel panel-default">
                <div class="panel-heading">
                    <strong>
                        <a href="{{ url('device/'.$deviceId) }}">
                            {{ $device?->sysName ?: $device?->hostname ?: ('device '.$deviceId) }}
                        </a>
                    </strong>
                </div>
                <div class="panel-body">
                    @include('netboxcontext::components.topology-drift', [
                        'drift' => $report,
                        'state' => $state,
                    ])
                </div>
            </div>
        @endforeach
    @endif

    {{ $mappings->links() }}
@endsection
