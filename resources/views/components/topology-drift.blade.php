{{--
    NetBox's documented cabling against LibreNMS's discovered neighbours.

    Only findings worth attention are listed; agreement is reported as a count
    in the summary line rather than as rows nobody reads. State is always a
    symbol *and* a word, never colour alone.

    @var \LibreNMS\Plugins\NetBoxContext\DTO\TopologyDriftReport $drift
    @var \LibreNMS\Plugins\NetBoxContext\Enums\DriftState|null $state
--}}
@php
    // The report decides what a given filter means; this view only renders it.
    $findings = $drift->findingsFor($state ?? null);
@endphp

@if($drift->summary())
    <p class="text-muted" style="margin: 4px 0;"><small>{{ $drift->summary() }}.</small></p>
@endif

@if($findings)
    <table class="table table-condensed" style="margin-bottom: 0;">
        <thead>
        <tr>
            <th style="width: 22%;">Interface</th>
            <th style="width: 22%;">State</th>
            <th>NetBox says</th>
            <th>LibreNMS discovered</th>
        </tr>
        </thead>
        <tbody>
        @foreach($findings as $finding)
            <tr>
                <td>
                    <a href="{{ url('port/'.$finding->portId) }}">{{ $finding->portName ?? ('port '.$finding->portId) }}</a>
                </td>
                <td class="{{ $finding->state->cssClass() }}">
                    {{ $finding->state->indicator() }} {{ $finding->state->label() }}
                </td>
                <td>
                    @if($finding->netboxSummary())
                        @if($finding->netboxRemoteLibrenmsDeviceId)
                            <a href="{{ url('device/'.$finding->netboxRemoteLibrenmsDeviceId) }}">{{ $finding->netboxSummary() }}</a>
                        @else
                            {{ $finding->netboxSummary() }}
                        @endif
                    @else
                        <span class="text-muted">No cable documented</span>
                    @endif
                </td>
                <td>
                    @if($finding->discoveredSummary())
                        @if($finding->discoveredRemoteDeviceId)
                            <a href="{{ url('device/'.$finding->discoveredRemoteDeviceId) }}">{{ $finding->discoveredSummary() }}</a>
                        @else
                            {{ $finding->discoveredSummary() }}
                        @endif
                        @if($finding->protocol)
                            <span class="text-muted"><small>({{ $finding->protocol }})</small></span>
                        @endif
                    @else
                        <span class="text-muted">No neighbour discovered</span>
                    @endif
                </td>
            </tr>
            @if($finding->reason)
                <tr>
                    <td colspan="4" class="text-muted" style="border-top: 0; padding-top: 0;">
                        <small>{{ $finding->reason }}</small>
                    </td>
                </tr>
            @endif
        @endforeach
        </tbody>
    </table>

    {{-- Stated once, under the table, rather than repeated on every row: the
         weakest category needs its caveat visible, not buried in a tooltip. --}}
    @php
        $caveats = collect($findings)
            ->map(fn ($finding) => $finding->state->caveat())
            ->filter()
            ->unique()
            ->values();
    @endphp

    @foreach($caveats as $caveat)
        <p class="text-muted" style="margin: 6px 0 0;"><small>{{ $caveat }}</small></p>
    @endforeach
@endif

@if($drift->uncomparedInterfaces > 0)
    <p class="text-muted" style="margin: 6px 0 0;">
        <small>
            {{ $drift->uncomparedInterfaces }}
            {{ \Illuminate\Support\Str::plural('cabled NetBox interface', $drift->uncomparedInterfaces) }}
            could not be compared, because no LibreNMS port is mapped to
            {{ $drift->uncomparedInterfaces === 1 ? 'it' : 'them' }}.
        </small>
    </p>
@endif
