# Changelog

All notable changes to LibreNMS NetBox Context are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project uses [semantic versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- **The device context panel now arrives fully folded.** Every section —
  device details, connections, topology, custom data and the comparison — is a
  native `<details>` fold that starts closed, so the panel costs a few lines on
  a device page an engineer scans in seconds and they open the one section they
  came for.
- Each closed header carries a count, so folding hides detail and never hides a
  disagreement: the comparison header reads `⚠ 2 mismatches` while shut, and the
  topology header `⚠ 1 finding`.
- No JavaScript and no Bootstrap collapse is involved, so keyboard and
  screen-reader behaviour comes from the browser and nothing breaks when
  LibreNMS changes its assets. Open/closed state is not remembered between page
  loads.

## [1.2.0] - 2026-08-20

### Added

- **A connection list on the device context panel.** Every cabled interface of
  the device, with the far-end device and interface, the remote site, and the
  cable — the device's physical neighbours on one screen instead of one port
  page at a time. The adjacency was already cached by the interface sync, so
  this adds no NetBox traffic.
- Far ends link into LibreNMS when the plugin has a resolved mapping for them
  and out to NetBox otherwise. An ambiguous mapping links to neither.
- Non-interface terminations (front port, rear port, circuit termination) are
  described as what they are, and endpoints NetBox reported as a cable peer
  rather than a traced path are labelled as such.
- `display.max_connections` (default 100) caps the list; the panel states the
  total whenever it truncates. The existing `display.connections` setting turns
  the section off entirely.
- **Topology drift.** NetBox's documented cabling compared against the
  neighbours LibreNMS discovered over LLDP and CDP, on the device panel and on
  a new **Topology** page at `/plugin/netbox-context/topology` covering every
  matched device. Five verdicts — match, wrong neighbour, not in NetBox, not
  discovered, not comparable — filterable on the page.
- The comparison is deliberately asymmetric about evidence: a discovered
  neighbour NetBox does not document is a warning, while a documented cable
  LibreNMS has not seen is only a notice and carries the reason why (LLDP and
  CDP only reveal peers that run them). Anything that cannot be judged is
  reported as *not comparable* rather than counted as drift.
- Every finding is anchored to a LibreNMS port with a resolved NetBox interface
  mapping; cabled NetBox interfaces without one are counted and stated as
  coverage instead of being dropped.
- Reads LibreNMS's `links` table read-only, and reports itself unavailable when
  that table is absent rather than reporting every cable as undiscovered.
- `display.topology_drift` (default on) turns the whole comparison off.

## [1.1.0] - 2026-08-19

### Added

- **A settings page in the plugin's own UI**, at
  `/plugin/netbox-context/settings` and as a *Settings* tab beside Status and
  the mapping pages. NetBox can now be connected without going through
  LibreNMS's plugin-admin screen: enter the URL and a read-only token and press
  **Save and test**, which stores the credentials and runs the full connection
  test in one action.
- The connection form is a shared partial, so the same form appears on
  LibreNMS's plugin-admin page; that panel now links to the full page for
  everything else instead of duplicating it.
- The status page leads with a **Connect NetBox** call to action while the
  plugin is unconfigured, and tells non-administrators to ask an administrator.
- The connection test result is rendered from a shared partial on both pages,
  per check, with the failing endpoint named.

### Fixed

- **Saving one form no longer resets settings that live on another.** An
  unchecked checkbox posts nothing, so a save that did not carry every checkbox
  would have read them all as "off" — silently disabling matching, comparison
  and display options. Each checkbox now posts a paired hidden `0`, and the
  controller writes only the settings the submitted form actually carried.
- `StatusService` exposes an explicit `token_configured` flag. The display
  string it already returned is either "not configured" or "•••• configured",
  and both contain the word "configured", so no view could test it correctly.

## [1.0.2] - 2026-08-19

### Fixed

- **The scheduler logged a CRITICAL every five minutes on an unconfigured
  install.** `netbox-context:sync` exited non-zero when NetBox was not
  configured, so Laravel's scheduler reported
  `Scheduled command [... netbox-context:sync --due] failed with exit code [1]`
  on every tick. Having nothing to do is not a failure: the sync and match
  commands now skip with a clear message and exit 0 when the plugin is
  unconfigured or its migrations have not run. `netbox-context:test` remains
  the command that reports configuration problems through its exit code.

- **The plugin's own pages returned HTTP 500 when its migrations had not been
  run.** Installing the package with Composer does not create its tables, and
  the status and mapping pages queried them unguarded. They now detect the
  missing tables and render the `migrate` command to run. The settings panel
  shows the same warning inline — it is rendered after the settings hook
  returns, so LibreNMS's per-hook try/catch cannot protect it.

- The status page catches any other failure and reports it on the page rather
  than becoming a 500. A diagnostic page that hides the diagnosis is worse
  than useless.

- `SettingStore` writes no longer fatal when the settings table is absent.

### Added

- `Support\Installation`, which reports exactly which plugin tables are
  missing and treats an unreachable database as "do not query".

## [1.0.1] - 2026-08-19

### Fixed

- **Critical: every page of LibreNMS could return HTTP 500 after installing
  the plugin.** LibreNMS includes each plugin's menu hook inside its global
  navigation, so `resources/views/menu.blade.php` renders on every page. That
  view resolved its link with a named route, and Laravel's `loadRoutesFrom()`
  is a no-op when the route table is cached — so on any instance that had run
  `artisan route:cache`, the plugin's route names did not exist and the view
  threw `RouteNotFoundException` on every request. LibreNMS's per-hook
  try/catch could not contain it, because the hook only returns a view name
  and the render happens later.

  Every plugin view now builds links through `Support\PluginRoutes`, which
  uses `url()` and cannot throw. `routes/web.php` shares its path prefix, so
  the two cannot drift apart. Three regression tests cover it: no view may
  reference a named route, the menu view must render with no routes
  registered, and every `PluginRoutes` URL must match a registered route path.

  Recovery on an affected instance: `php artisan optimize:clear`.

## [1.0.0] - 2026-08-19

First release. A read-only NetBox context and comparison integration for
LibreNMS.

### Added

- **NetBox device context panel** on the LibreNMS device overview: status,
  site, location, role, tenant, manufacturer, model, serial, asset tag, rack
  and position, primary and out-of-band IPs, platform, tags and selected
  custom fields, with a direct link to the object in NetBox.
- **NetBox interface context tab** on the LibreNMS port page: name, label,
  description, type, configured speed, MTU, enabled state, 802.1Q mode,
  untagged and tagged VLANs, assigned IP addresses, VRF, custom fields.
- **Physical connection context**: the far end of a cable as NetBox traces it,
  including cable label, status and type. Terminations that are not device
  interfaces — front ports, rear ports, circuit terminations — are described as
  what they are rather than presented as a device interface.
- **Circuit context** where an interface's path terminates on a circuit:
  circuit ID, provider, type, status, tenant, committed rate and description.
- **Consistency comparison** of NetBox intent against LibreNMS observation, for
  hostname, management IP, serial number, hardware model and platform on
  devices, and speed, MTU, description and administrative state on interfaces.
- **Device matching**: persisted mapping, manual mapping, exact hostname,
  primary IPv4/IPv6, unique short hostname, and optional serial number. Every
  step requires a unique candidate; ambiguity is reported, never guessed.
- **Interface matching**: persisted mapping, manual mapping, exact interface
  name, and an extensible vendor abbreviation normalisation
  (`Te1/1/1` = `TenGigabitEthernet1/1/1`), always scoped to the device's own
  NetBox object.
- **Manual and locked mappings**, which automatic matching never overrides.
- **Scheduled synchronisation** of devices, interfaces, cabling, interface
  addresses and circuits, with per-dataset intervals, paginated API access,
  chunked bulk upserts and content hashing so unchanged objects are not
  rewritten.
- **Safe reconciliation**: objects NetBox did not return are marked stale only
  after a run that traversed its whole dataset, and are never deleted.
- **Cache staleness** shown on every panel, with a configurable threshold.
- **Status page and `netbox-context:status`**: connection details, NetBox
  version, cache counts, mapping tallies and recent synchronisation runs.
- **Connection test** covering reachability, TLS, authentication and read
  access to each endpoint the plugin uses.
- **Administrative pages** for device and interface mappings, including
  unmatched and ambiguous lists and manual mapping management.
- **Console commands**: `netbox-context:test`, `netbox-context:sync`
  (`--devices`, `--interfaces`, `--circuits`, `--full`, `--due`, `--no-match`),
  `netbox-context:match` (`--device=`, `--prune`) and `netbox-context:status`.
- Encrypted-at-rest API token storage, with environment variables taking
  precedence and an empty settings field meaning "keep the current token".

### Migrations

- `netbox_context_devices`
- `netbox_context_interfaces`
- `netbox_context_circuits`
- `netbox_context_device_mappings`
- `netbox_context_interface_mappings`
- `netbox_context_sync_runs`
- `netbox_context_settings`

All create-only and guarded with `hasTable`; no LibreNMS core table is
modified and no foreign key is added to one.

### Requirements

- LibreNMS 24.9.0 or later — the first release that ships
  `librenms/plugin-interfaces`, which this package's hooks implement.
  Developed and reviewed against 26.7.0.
- PHP 8.2 or later
- NetBox 3.5 or later, including 4.x

### Security

- Read-only NetBox permissions are sufficient; the plugin never writes to
  NetBox.
- TLS verification is on by default and can only be disabled by an
  administrator, with the consequence stated in the UI.
- Redirects are never followed automatically; a redirect to another host is
  refused so the API token is not forwarded to it.
- All plugin routes require authentication; administrative routes require
  `netbox-context.admin` (which LibreNMS `plugin.admin` holders and
  administrators inherit), and state-changing requests carry CSRF protection.
- Device and port panels defer to LibreNMS's own device and port policies, so
  the plugin never widens what a user can see.
- The API token is never rendered, logged, or returned to the browser.

[1.2.0]: https://github.com/Drakelid/netboxcontext/releases/tag/v1.2.0
[1.1.0]: https://github.com/Drakelid/netboxcontext/releases/tag/v1.1.0
[1.0.2]: https://github.com/Drakelid/netboxcontext/releases/tag/v1.0.2
[1.0.1]: https://github.com/Drakelid/netboxcontext/releases/tag/v1.0.1
[1.0.0]: https://github.com/Drakelid/netboxcontext/releases/tag/v1.0.0
