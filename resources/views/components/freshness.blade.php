{{--
    Cache age, shown on every panel.

    A stale cache is stated plainly rather than hidden: during an incident the
    engineer needs to know whether they are looking at NetBox as it is now or
    as it was an hour ago.
--}}
@if($freshness->isStale)
    <div class="tw:px-4 tw:py-2 tw:text-sm tw:text-amber-700 tw:dark:text-amber-400">
        <i class="fa fa-exclamation-triangle fa-fw" aria-hidden="true"></i>
        <strong>NetBox data is stale.</strong>
        Last successful synchronisation: {{ $freshness->humanAge() }}@if($freshness->lastSyncAt) ({{ $freshness->lastSyncAt->toDateTimeString() }})@endif.
    </div>
@else
    <div class="tw:px-4 tw:py-2 tw:text-xs tw:text-neutral-500 tw:dark:text-neutral-400">
        Last NetBox sync: {{ $freshness->humanAge() }}
    </div>
@endif
