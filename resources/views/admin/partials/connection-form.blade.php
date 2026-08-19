{{--
    The NetBox connection form.

    This is the one screen an operator must be able to find, so it is its own
    form and its own panel, separate from the tuning options. Saving it never
    touches any other setting: only the fields posted here are written, and
    each checkbox carries a hidden 0 so "unchecked" is distinguishable from
    "not on this form".
--}}
@php
    /** @var \LibreNMS\Plugins\NetBoxContext\Services\SettingStore $store */
    $connected = ($status['connection']['url'] ?? null) !== null && $store->tokenIsConfigured();
@endphp

<div class="panel {{ $connected ? 'panel-default' : 'panel-warning' }}">
    <div class="panel-heading">
        <strong>NetBox connection</strong>
    </div>

    <div class="panel-body">
        @unless($connected)
            <p>
                <i class="fa fa-plug fa-fw" aria-hidden="true"></i>
                <strong>NetBox is not connected yet.</strong>
                Enter the URL of your NetBox instance and a read-only API token, then use
                <em>Save and test</em>. Nothing is synchronised until this succeeds.
            </p>
        @endunless

        <form method="post" action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::settingsUpdate() }}">
            @csrf

            <div class="form-group">
                <label for="nbc-url">NetBox URL</label>
                <input class="form-control" id="nbc-url" name="connection_url" type="text"
                       placeholder="https://netbox.example.net"
                       value="{{ old('connection_url', $store->string('connection.url')) }}">
                <span class="help-block">
                    The base URL only — no <code>/api</code> suffix. Only http and https are accepted,
                    and a URL containing credentials is rejected. A NetBox on a private address is fine.
                </span>
            </div>

            <div class="form-group">
                <label for="nbc-token">API token</label>
                <input class="form-control" id="nbc-token" name="connection_token" type="password"
                       autocomplete="new-password" placeholder="leave blank to keep the current token">
                <span class="help-block">
                    Current token:
                    <strong>{{ \LibreNMS\Plugins\NetBoxContext\Support\Redactor::mask($store->tokenIsConfigured() ? 'set' : null) }}</strong>
                    @if($store->tokenIsConfigured())
                        ({{ $store->tokenComesFromEnvironment() ? 'from the environment' : 'stored encrypted in the database' }})
                    @endif
                    <br>
                    Leaving this blank keeps the stored token. A <strong>read-only</strong> NetBox token
                    is all the plugin needs — it never writes to NetBox.
                </span>
            </div>

            <div class="checkbox">
                <label>
                    <input name="connection_verify_tls" type="hidden" value="0">
                    <input name="connection_verify_tls" type="checkbox" value="1"
                           @checked($store->bool('connection.verify_tls', true))>
                    Verify TLS certificates
                </label>
                <span class="help-block text-warning">
                    Turning this off exposes the API token to anyone able to intercept the connection.
                    Leave it on unless you are knowingly testing against a self-signed NetBox.
                </span>
            </div>

            <button class="btn btn-primary" type="submit" name="action" value="save_and_test">
                Save and test
            </button>
            <button class="btn btn-default" type="submit" name="action" value="save">
                Save
            </button>

            @if($store->tokenIsConfigured() && ! $store->tokenComesFromEnvironment())
                <span class="pull-right">
                    <a href="#" onclick="event.preventDefault(); document.getElementById('nbc-remove-token').submit();"
                       class="text-danger">Remove stored token</a>
                </span>
            @endif
        </form>

        @if($store->tokenIsConfigured() && ! $store->tokenComesFromEnvironment())
            <form id="nbc-remove-token" method="post" style="display: none;"
                  action="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::tokenRemove() }}"
                  onsubmit="return confirm('Remove the stored NetBox API token?');">
                @csrf
                @method('DELETE')
            </form>
        @endif
    </div>
</div>

@include('netboxcontext::admin.partials.test-result')
