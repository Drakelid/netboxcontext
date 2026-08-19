@php
    /** @var \LibreNMS\Plugins\NetBoxContext\DTO\InterfaceContext $context */
    $netbox = $context->netboxInterface;
    $connection = $context->connection;

    $rows = $netbox === null ? [] : array_filter([
        'NetBox interface' => $netbox->name,
        'Label' => $netbox->label,
        'Description' => $netbox->description,
        'Type' => $netbox->type_label ?? $netbox->type,
        'Configured speed' => $context->speedDisplay,
        'MTU' => $netbox->mtu,
        'Enabled' => $netbox->enabled === null ? null : ($netbox->enabled ? 'Yes' : 'No'),
        'Mode' => $netbox->mode,
        'Untagged VLAN' => $context->untaggedVlan,
        'VRF' => $context->vrf,
    ], fn ($value) => $value !== null && $value !== '');
@endphp

<div class="panel panel-default">
    <div class="panel-heading">
        <strong>NetBox Interface Context</strong>
        @if($context->netboxUrl)
            <a class="pull-right" href="{{ $context->netboxUrl }}" rel="noopener noreferrer" target="_blank">Open in NetBox</a>
        @endif
    </div>

    <div class="panel-body">
        @if($context->error)
            <p>
                <i class="fa fa-exclamation-triangle fa-fw text-warning" aria-hidden="true"></i>
                {{ $context->error }}
            </p>
        @elseif($netbox === null)
            @if($context->deviceUnmatched)
                <p>
                    <i class="fa fa-info-circle fa-fw" aria-hidden="true"></i>
                    <strong>The parent device is not matched to NetBox,</strong>
                    so its interfaces cannot be matched either.
                </p>
            @elseif($context->state === \LibreNMS\Plugins\NetBoxContext\Enums\MappingState::Ambiguous)
                <p>
                    <i class="fa fa-exclamation-triangle fa-fw text-warning" aria-hidden="true"></i>
                    <strong>Multiple possible NetBox interfaces found.</strong> Manual mapping required.
                </p>
                @if($context->candidates)
                    <ul>
                        @foreach($context->candidates as $candidate)
                            <li>{{ $candidate['label'] }}</li>
                        @endforeach
                    </ul>
                @endif
            @elseif($context->state === \LibreNMS\Plugins\NetBoxContext\Enums\MappingState::Stale)
                <p>
                    <i class="fa fa-exclamation-triangle fa-fw text-warning" aria-hidden="true"></i>
                    <strong>The mapped NetBox interface is no longer in the cache.</strong>
                </p>
            @else
                <p>
                    <i class="fa fa-info-circle fa-fw" aria-hidden="true"></i>
                    <strong>This interface is not documented in NetBox.</strong>
                </p>
            @endif

            @if($context->matchReason)
                <p class="text-muted"><small>{{ $context->matchReason }}</small></p>
            @endif

            @if(array_filter($context->diagnostics))
                <table class="table table-condensed">
                    <tbody>
                    @foreach($context->diagnostics as $label => $value)
                        @if($value)
                            <tr>
                                <td style="width: 35%;">{{ $label }}</td>
                                <td>{{ $value }}</td>
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                </table>
            @endif

            @can('netbox-context.admin')
                <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::interfaceMappings(['device_id' => $context->deviceId]) }}">Map this interface manually</a>
            @endcan
        @else
            <table class="table table-condensed">
                <tbody>
                @foreach($rows as $label => $value)
                    <tr>
                        <td style="width: 30%;">{{ $label }}</td>
                        <td>{{ $value }}</td>
                    </tr>
                @endforeach

                @if($context->taggedVlans)
                    <tr>
                        <td>Tagged VLANs</td>
                        <td>
                            {{ implode(', ', $context->taggedVlans) }}
                            @if($context->taggedVlansTruncated)
                                <span class="text-muted">&hellip; (list truncated)</span>
                            @endif
                        </td>
                    </tr>
                @endif

                @if($context->ipAddresses)
                    <tr>
                        <td>IP addresses</td>
                        <td>{{ implode(', ', $context->ipAddresses) }}</td>
                    </tr>
                @endif
                </tbody>
            </table>

            @if($connection->documented)
                <h4>Connection</h4>
                @if($connection->isInterfaceToInterface())
                    <p style="line-height: 1.4;">
                        <strong>{{ $connection->remoteDevice }}</strong> / {{ $connection->remoteInterface }}
                        @if($connection->cableLabel)
                            <br><span class="text-muted">cable {{ $connection->cableLabel }}</span>
                        @endif
                    </p>
                @else
                    {{-- Not a device interface: say what it actually is rather
                         than presenting a patch panel as a router port. --}}
                    <p>
                        Connection documented in NetBox.<br>
                        <span class="text-muted">Remote termination type:</span>
                        {{ $connection->terminationTypeLabel ?? $connection->terminationType ?? 'unknown' }}
                        @if($connection->endpointDescription)
                            <br><span class="text-muted">Remote endpoint:</span> {{ $connection->endpointDescription }}
                        @endif
                    </p>
                @endif

                <table class="table table-condensed">
                    <tbody>
                    @if($connection->remoteSite)
                        <tr><td style="width: 30%;">Remote site</td><td>{{ $connection->remoteSite }}</td></tr>
                    @endif
                    @if($connection->remoteLocation)
                        <tr><td>Remote location</td><td>{{ $connection->remoteLocation }}</td></tr>
                    @endif
                    @if($connection->cableLabel)
                        <tr>
                            <td>Cable</td>
                            <td>
                                @if($connection->cableUrl)
                                    <a href="{{ $connection->cableUrl }}" rel="noopener noreferrer" target="_blank">{{ $connection->cableLabel }}</a>
                                @else
                                    {{ $connection->cableLabel }}
                                @endif
                                @if($connection->cableStatus)
                                    <span class="text-muted">({{ $connection->cableStatus }})</span>
                                @endif
                            </td>
                        </tr>
                    @endif
                    @if($connection->cableType)
                        <tr><td>Cable type</td><td>{{ $connection->cableType }}</td></tr>
                    @endif
                    </tbody>
                </table>
            @endif

            @if($context->circuit)
                <h4>Circuit</h4>
                <table class="table table-condensed">
                    <tbody>
                    <tr>
                        <td style="width: 30%;">Circuit ID</td>
                        <td>
                            @if($context->circuit->netbox_url)
                                <a href="{{ $context->circuit->netbox_url }}" rel="noopener noreferrer" target="_blank">{{ $context->circuit->cid }}</a>
                            @else
                                {{ $context->circuit->cid }}
                            @endif
                        </td>
                    </tr>
                    @if($context->circuit->provider)
                        <tr><td>Provider</td><td>{{ $context->circuit->provider }}</td></tr>
                    @endif
                    @if($context->circuit->circuit_type)
                        <tr><td>Type</td><td>{{ $context->circuit->circuit_type }}</td></tr>
                    @endif
                    @if($context->circuit->status)
                        <tr><td>Status</td><td>{{ $context->circuit->status }}</td></tr>
                    @endif
                    @if($context->circuit->tenant_name)
                        <tr><td>Tenant</td><td>{{ $context->circuit->tenant_name }}</td></tr>
                    @endif
                    @if($context->circuit->commitRateDisplay())
                        <tr><td>Committed rate</td><td>{{ $context->circuit->commitRateDisplay() }}</td></tr>
                    @endif
                    @if($context->circuit->description)
                        <tr><td>Description</td><td>{{ $context->circuit->description }}</td></tr>
                    @endif
                    </tbody>
                </table>
            @endif

            @if($context->customFields)
                <h4>Custom data</h4>
                @include('netboxcontext::components.custom-fields', ['fields' => $context->customFields])
            @endif

            @if($context->comparisons)
                <h4>Configuration comparison</h4>
                @include('netboxcontext::components.comparison', ['comparisons' => $context->comparisons])
            @endif

            @if($context->matchMethodLabel)
                <p class="text-muted" style="margin-top: 8px;">
                    <small>Matched by {{ $context->matchMethodLabel }}@if($context->matchConfidence) (confidence {{ $context->matchConfidence }})@endif.</small>
                </p>
            @endif
        @endif

        @include('netboxcontext::components.freshness', ['freshness' => $context->freshness])
    </div>
</div>
