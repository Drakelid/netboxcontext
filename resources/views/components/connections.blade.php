{{--
    The device's documented cabling.

    Every value here was resolved by ConnectionListService; this view only
    chooses markup. The far end links into LibreNMS when the plugin has a
    mapping for it and out to NetBox otherwise, because the next page an
    engineer wants after "what is on the other end?" is that device.

    @var \LibreNMS\Plugins\NetBoxContext\DTO\ConnectionList $connections
--}}
<table class="table table-condensed" style="margin-bottom: 0;">
    <thead>
    <tr>
        <th style="width: 30%;">Interface</th>
        <th>Connects to</th>
        <th style="width: 25%;">Cable</th>
    </tr>
    </thead>
    <tbody>
    @foreach($connections->connections as $connection)
        <tr>
            <td>
                @if($connection->localInterfaceUrl)
                    <a href="{{ $connection->localInterfaceUrl }}" rel="noopener noreferrer" target="_blank">{{ $connection->localInterfaceName }}</a>
                @else
                    {{ $connection->localInterfaceName }}
                @endif
            </td>

            <td>
                @if($connection->isInterfaceToInterface())
                    @if($connection->remoteLibrenmsDeviceId)
                        <a href="{{ url('device/'.$connection->remoteLibrenmsDeviceId) }}"><strong>{{ $connection->remoteDevice }}</strong></a>
                    @elseif($connection->remoteDeviceUrl)
                        <a href="{{ $connection->remoteDeviceUrl }}" rel="noopener noreferrer" target="_blank"><strong>{{ $connection->remoteDevice }}</strong></a>
                    @else
                        <strong>{{ $connection->remoteDevice }}</strong>
                    @endif
                    <span class="text-muted">/</span> {{ $connection->remoteInterface }}
                @else
                    {{-- Not a device interface. Say what it is rather than
                         flattening a patch panel into a router port. --}}
                    <span class="text-muted">{{ $connection->terminationTypeLabel ?? $connection->terminationType ?? 'Endpoint not resolved' }}</span>
                    @if($connection->endpointDescription)
                        &mdash; {{ $connection->endpointDescription }}
                    @endif
                @endif

                @if($connection->remoteSite)
                    <br><small class="text-muted">{{ $connection->remoteSite }}@if($connection->remoteLocation) &middot; {{ $connection->remoteLocation }}@endif</small>
                @endif

                @unless($connection->traced)
                    {{-- link_peers, not connected_endpoints: this is the near
                         side of a patch, so do not present it as the far end. --}}
                    <br><small class="text-muted"><i class="fa fa-info-circle fa-fw" aria-hidden="true"></i>Cable peer &mdash; path not traced by NetBox</small>
                @endunless
            </td>

            <td>
                @if($connection->cableLabel)
                    @if($connection->cableUrl)
                        <a href="{{ $connection->cableUrl }}" rel="noopener noreferrer" target="_blank">{{ $connection->cableLabel }}</a>
                    @else
                        {{ $connection->cableLabel }}
                    @endif
                    @if($connection->cableStatus)
                        <br><small class="text-muted">{{ $connection->cableStatus }}@if($connection->cableType) &middot; {{ $connection->cableType }}@endif</small>
                    @elseif($connection->cableType)
                        <br><small class="text-muted">{{ $connection->cableType }}</small>
                    @endif
                @else
                    <span class="text-muted">&ndash;</span>
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>

@if($connections->truncated)
    <p class="text-muted" style="margin: 6px 0 0;">
        <small>
            Showing {{ $connections->shown() }} of {{ $connections->total }} documented connections.
            @can('netbox-context.admin')
                Raise <em>Maximum connections shown</em> in the plugin settings to see more.
            @endcan
        </small>
    </p>
@endif
