{{--
    The panel arrives fully folded: the device page is scanned in seconds and
    an engineer opens the one section they came for.

    Folding is native <details>/<summary> — no JavaScript, no Bootstrap
    collapse, nothing to break when LibreNMS changes its assets, and keyboard
    and screen-reader behaviour comes free. Two consequences worth keeping:
    `display: list-item` is restated on every summary because a CSS reset that
    sets it to block silently removes the disclosure triangle, leaving a fold
    nobody can tell is foldable; and every closed header carries a count, so
    folding hides detail and never hides a disagreement.

    State is not persisted between page loads — that would need JavaScript and
    somewhere to keep it.
--}}
@php
    /** @var \LibreNMS\Plugins\NetBoxContext\DTO\DeviceContext $context */
    $netbox = $context->netboxDevice;

    // Only rows that have a value are rendered; an overview panel full of
    // dashes is noise on a page an engineer scans in seconds.
    $rows = $netbox === null ? [] : array_filter([
        'NetBox status' => $netbox->status,
        'Site' => $netbox->site_name,
        'Location' => $netbox->location_name,
        'Device role' => $netbox->role_name,
        'Tenant' => $netbox->tenant_name,
        'Manufacturer' => $netbox->manufacturer,
        'Model' => $netbox->device_type,
        'Serial' => $netbox->serial,
        'Asset tag' => $netbox->asset_tag,
        'Rack' => $netbox->rackDisplay(),
        'Primary IP' => $netbox->primary_ip4_cidr ?? $netbox->primary_ip4,
        'Primary IPv6' => $netbox->primary_ip6_cidr ?? $netbox->primary_ip6,
        'OOB IP' => $netbox->oob_ip,
        'Platform' => $netbox->platform,
    ], fn ($value) => $value !== null && $value !== '');

    // Every section is closed on arrival, so each closed header has to carry
    // enough to decide whether opening it is worth it — and, where the section
    // reports a disagreement, how many. Folding must hide detail, never signal.
    $detailsSummary = $netbox === null ? null : implode(' · ', array_filter([
        $netbox->status,
        $netbox->site_name,
    ]));

    $mismatches = count($context->mismatches());
    $driftFindings = count($context->drift->drift());
@endphp

<div class="overview-panel tw:mb-5">
    <div class="tw:px-4 tw:py-2.5 tw:bg-neutral-100 tw:border-b tw:border-gray-300 tw:text-neutral-700 tw:dark:bg-dark-gray-200 tw:dark:border-zinc-800 tw:dark:text-dark-white-200">
        <i class="fa fa-sitemap fa-fw" aria-hidden="true"></i>
        <strong>NetBox Device Context</strong>
        @if($context->netboxUrl)
            <a class="tw:float-right" href="{{ $context->netboxUrl }}" rel="noopener noreferrer" target="_blank">Open in NetBox</a>
        @endif
    </div>

    <div class="tw:flex tw:min-w-0 tw:flex-col tw:bg-white tw:divide-y tw:divide-gray-300 tw:dark:bg-dark-gray-400 tw:dark:divide-zinc-800">
        @if($context->error)
            <div class="tw:px-4 tw:py-3">
                <i class="fa fa-exclamation-triangle fa-fw text-warning" aria-hidden="true"></i>
                {{ $context->error }}
            </div>
        @elseif($netbox === null)
            <div class="tw:px-4 tw:py-3">
                @if($context->state === \LibreNMS\Plugins\NetBoxContext\Enums\MappingState::Ambiguous)
                    <p>
                        <i class="fa fa-exclamation-triangle fa-fw text-warning" aria-hidden="true"></i>
                        <strong>NetBox match is ambiguous.</strong>
                        More than one NetBox device could be this one, so none was chosen.
                    </p>
                    @if($context->candidates)
                        <p class="text-muted" style="margin-bottom: 4px;">Possible NetBox devices:</p>
                        <ul>
                            @foreach($context->candidates as $candidate)
                                <li>{{ $candidate['label'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                @elseif($context->state === \LibreNMS\Plugins\NetBoxContext\Enums\MappingState::Stale)
                    <p>
                        <i class="fa fa-exclamation-triangle fa-fw text-warning" aria-hidden="true"></i>
                        <strong>The mapped NetBox device is no longer in the cache.</strong>
                        It may have been deleted in NetBox, or the cache has not been synchronised yet.
                    </p>
                @else
                    <p>
                        <i class="fa fa-info-circle fa-fw" aria-hidden="true"></i>
                        <strong>This device is not matched to NetBox.</strong>
                    </p>
                @endif

                @if($context->matchReason)
                    <p class="text-muted"><small>{{ $context->matchReason }}</small></p>
                @endif

                @if(array_filter($context->diagnostics))
                    <table class="table table-condensed" style="margin-bottom: 0;">
                        <tbody>
                        @foreach($context->diagnostics as $label => $value)
                            @if($value)
                                <tr>
                                    <td style="width: 45%;">{{ $label }}</td>
                                    <td>{{ $value }}</td>
                                </tr>
                            @endif
                        @endforeach
                        </tbody>
                    </table>
                @endif

                @can('netbox-context.admin')
                    <p style="margin-top: 8px;">
                        <a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::deviceMappings() }}">Map this device manually</a>
                    </p>
                @endcan
            </div>
        @else
            <details class="tw:px-4 tw:py-2">
                <summary style="cursor: pointer; display: list-item;">
                    <strong class="text-muted">Device details</strong>
                    @if($detailsSummary)
                        <span class="text-muted"><small>&middot; {{ $detailsSummary }}</small></span>
                    @endif
                </summary>
                <table class="table table-condensed" style="margin: 8px 0 0;">
                    <tbody>
                    @foreach($rows as $label => $value)
                        <tr>
                            <td style="width: 40%;">{{ $label }}</td>
                            <td>{{ $value }}</td>
                        </tr>
                    @endforeach
                    @if($netbox->tags())
                        <tr>
                            <td>Tags</td>
                            <td>{{ implode(', ', $netbox->tags()) }}</td>
                        </tr>
                    @endif
                    </tbody>
                </table>
            </details>

            @if($context->hasConnections())
                <details class="tw:px-4 tw:py-2">
                    <summary style="cursor: pointer; display: list-item;">
                        <strong class="text-muted">Connections</strong>
                        <span class="text-muted"><small>&middot; {{ $context->connections->total }} documented in NetBox</small></span>
                    </summary>
                    <div style="margin-top: 8px;">
                        @include('netboxcontext::components.connections', ['connections' => $context->connections])
                    </div>
                </details>
            @endif

            @if($context->hasDrift())
                <details class="tw:px-4 tw:py-2">
                    <summary style="cursor: pointer; display: list-item;">
                        <strong class="text-muted">Topology &mdash; NetBox &harr; discovered</strong>
                        {{-- The count rides on the closed header: a folded --}}
                        {{-- section must not be able to hide a disagreement. --}}
                        @if($driftFindings)
                            <span class="text-warning"><small>&middot; {{ "\u{26A0}" }} {{ $driftFindings }} {{ \Illuminate\Support\Str::plural('finding', $driftFindings) }}</small></span>
                        @elseif($context->drift->summary())
                            <span class="text-muted"><small>&middot; {{ $context->drift->summary() }}</small></span>
                        @endif
                    </summary>
                    <div style="margin-top: 8px;">
                        @include('netboxcontext::components.topology-drift', ['drift' => $context->drift])
                    </div>
                </details>
            @endif

            @if($context->customFields)
                <details class="tw:px-4 tw:py-2">
                    <summary style="cursor: pointer; display: list-item;">
                        <strong class="text-muted">Custom data</strong>
                        <span class="text-muted"><small>&middot; {{ count($context->customFields) }} {{ \Illuminate\Support\Str::plural('field', count($context->customFields)) }}</small></span>
                    </summary>
                    <div style="margin-top: 8px;">
                        @include('netboxcontext::components.custom-fields', ['fields' => $context->customFields])
                    </div>
                </details>
            @endif

            @if($context->comparisons)
                <details class="tw:px-4 tw:py-2">
                    <summary style="cursor: pointer; display: list-item;">
                        <strong class="text-muted">NetBox &harr; LibreNMS</strong>
                        @if($mismatches)
                            <span class="text-warning"><small>&middot; {{ "\u{26A0}" }} {{ $mismatches }} {{ \Illuminate\Support\Str::plural('mismatch', $mismatches) }}</small></span>
                        @else
                            <span class="text-muted"><small>&middot; {{ "\u{2713}" }} all {{ count($context->comparisons) }} compared fields match</small></span>
                        @endif
                    </summary>
                    <div style="margin-top: 8px;">
                        @include('netboxcontext::components.comparison', ['comparisons' => $context->comparisons])
                    </div>
                </details>
            @endif

            @if($context->matchMethodLabel)
                <div class="tw:px-4 tw:py-2 tw:text-xs tw:text-neutral-500 tw:dark:text-neutral-400">
                    Matched by {{ $context->matchMethodLabel }}@if($context->matchConfidence) (confidence {{ $context->matchConfidence }})@endif.
                </div>
            @endif
        @endif

        @include('netboxcontext::components.freshness', ['freshness' => $context->freshness])
    </div>
</div>
