{{--
    Result of the last connection test, flashed through the session.

    Each check is reported separately so the failure points at the fix: a 403
    on interfaces is a NetBox permission problem, not a networking one. The
    result never contains a response body, a header, or the token.
--}}
@php $test = session('netbox-context-test'); @endphp

@if(is_array($test))
    <div class="panel {{ $test['ok'] ? 'panel-success' : 'panel-danger' }}">
        <div class="panel-heading">
            <strong>Connection test</strong>
            @if($test['ok'])
                &mdash; NetBox is reachable and the token works
            @else
                &mdash; NetBox is not usable with the current configuration
            @endif
        </div>
        <table class="table table-condensed" style="margin-bottom: 0;">
            <tbody>
            @foreach($test['checks'] as $check)
                <tr>
                    <td style="width: 25%;">{{ $check['label'] }}</td>
                    <td style="width: 10%;" class="{{ $check['ok'] ? 'text-success' : 'text-danger' }}">
                        <span aria-hidden="true">{{ $check['ok'] ? "\u{2713}" : "\u{26A0}" }}</span>
                        {{ $check['ok'] ? 'OK' : 'FAILED' }}
                    </td>
                    <td>{{ $check['detail'] }}</td>
                </tr>
            @endforeach
            @if($test['latency_ms'] !== null)
                <tr>
                    <td>API latency</td>
                    <td colspan="2">{{ $test['latency_ms'] }} ms</td>
                </tr>
            @endif
            </tbody>
        </table>
    </div>
@endif
