{{--
    Rendered inside LibreNMS's global navigation, so this view is on every
    page of the instance. It must never be able to throw: the link is built
    with url() and never with a named-route lookup, because a cached route
    table makes the plugin's route names unresolvable and would take the whole
    UI down. See Support\PluginRoutes.
--}}
<a href="{{ \LibreNMS\Plugins\NetBoxContext\Support\PluginRoutes::status() }}">
    <i class="fa fa-sitemap fa-fw fa-lg" aria-hidden="true"></i> NetBox Context
</a>
