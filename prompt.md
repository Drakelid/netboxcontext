# Claude Code Development Task: LibreNMS NetBox Context Plugin

You are a senior PHP/Laravel, LibreNMS, NetBox, network automation, and NMS integration engineer.

Your task is to **design, implement, test, document, and production-harden a complete LibreNMS package plugin that integrates NetBox context directly into LibreNMS device and interface views.**

The plugin must be suitable for a production ISP/NOC environment containing **thousands of network devices and potentially hundreds of thousands of interfaces**.

The plugin must be designed so that NetBox is treated as the **source of truth for intended configuration, inventory, topology, physical connectivity, ownership, and metadata**, while LibreNMS remains the **source of truth for live operational state and monitoring telemetry**.

The plugin should be named:

**LibreNMS NetBox Context**

Suggested Composer/package name:

`<vendor>/librenms-netbox-context`

Suggested namespace:

`LibreNMSNetBoxContext`

Do not modify LibreNMS core files.

The plugin must survive normal LibreNMS updates and `daily.sh`.

---

# 1. Primary Objective

Implement two major integrations:

1. **NetBox Device Context**

   * Display NetBox information directly on the LibreNMS Device Overview page.

2. **NetBox Interface Context**

   * Display NetBox information for the currently viewed LibreNMS interface/port using a LibreNMS Port Tab/plugin hook.

The integration must do more than simply mirror NetBox fields.

It should compare:

**NetBox intended state**

against:

**LibreNMS observed state**

and clearly highlight inconsistencies.

Examples:

* interface speed mismatch
* description mismatch
* MTU mismatch
* device identity mismatch
* missing interface in NetBox
* NetBox interface that cannot be matched to LibreNMS
* NetBox device that cannot be matched to LibreNMS
* stale NetBox data
* ambiguous matches

The plugin must never silently make unsafe guesses.

---

# 2. Mandatory Initial Research

Before modifying or creating code:

1. Inspect the currently installed LibreNMS source tree.
2. Determine the exact LibreNMS version.
3. Inspect the current plugin/package architecture used by this LibreNMS version.
4. Inspect the official LibreNMS example plugin if available.
5. Find the current definitions/interfaces for:

   * Device Overview hooks
   * Port Tab hooks
   * plugin settings
   * service providers
   * routing
   * migrations
   * authorization
   * commands
   * scheduled commands/tasks
6. Inspect the LibreNMS Device and Port models instead of assuming property names.
7. Determine how LibreNMS currently identifies:

   * device ID
   * hostname
   * management IP
   * port ID
   * ifName
   * ifDescr
   * ifAlias
   * interface speed
   * MTU
   * operational/admin state
8. Inspect the current NetBox API schema/version that the configured server exposes.
9. Do not blindly hard-code response structures if they differ between supported NetBox versions.
10. Use current official LibreNMS and NetBox documentation as the primary reference.

If an architectural assumption in this prompt conflicts with the current LibreNMS plugin API, implement the equivalent using the supported current API and document the deviation.

Do not solve compatibility issues by modifying LibreNMS core.

---

# 3. Architectural Requirements

Build this as a **LibreNMS package plugin**, not a local core patch.

Use a clean service-oriented design.

Suggested architecture:

```text
NetBox
   │
   │ REST API
   ▼
NetBoxApiClient
   │
   ├── Device API
   ├── Interface API
   ├── Cable/connection API
   ├── Circuit API
   ├── VLAN/IP API
   └── Custom fields
   │
   ▼
Synchronization Services
   │
   ├── DeviceSyncService
   ├── InterfaceSyncService
   ├── ConnectionSyncService
   └── CircuitSyncService
   │
   ▼
Local Plugin Database Cache
   │
   ├── cached NetBox devices
   ├── cached NetBox interfaces
   ├── connections
   ├── circuits
   ├── device mappings
   ├── interface mappings
   └── synchronization history
   │
   ▼
Correlation Layer
   │
   ├── DeviceMatcher
   ├── InterfaceMatcher
   ├── ComparisonService
   └── ContextService
   │
   ├─────────────────────────┐
   ▼                         ▼
Device Overview Hook      Port Tab Hook
```

UI requests must read primarily from the local cache.

**Do not query NetBox every time a LibreNMS page is opened.**

NetBox API failures must therefore not break LibreNMS device or port pages.

---

# 4. Suggested Package Structure

Adapt this structure to the current LibreNMS package conventions discovered during research:

```text
librenms-netbox-context/
├── composer.json
├── README.md
├── LICENSE
├── CHANGELOG.md
├── config/
│   └── netbox-context.php
├── database/
│   └── migrations/
├── hooks/
│   ├── DeviceOverview.php
│   └── PortTab.php
├── resources/
│   └── views/
│       ├── device-overview.blade.php
│       ├── port-tab.blade.php
│       ├── settings.blade.php
│       ├── components/
│       └── status.blade.php
├── routes/
│   └── web.php
├── src/
│   ├── NetBoxContextServiceProvider.php
│   ├── Console/
│   ├── Controllers/
│   ├── Models/
│   ├── Services/
│   │   ├── Api/
│   │   ├── Sync/
│   │   ├── Matching/
│   │   └── Comparison/
│   ├── DTO/
│   ├── Exceptions/
│   └── Support/
└── tests/
    ├── Unit/
    ├── Feature/
    └── Fixtures/
```

Avoid huge classes.

Separate API transport, synchronization, matching, comparison, persistence, and presentation logic.

---

# 5. NetBox REST Client

Implement a dedicated:

`NetBoxApiClient`

It must support:

* configurable NetBox base URL
* API token authentication
* TLS certificate validation
* configurable connection timeout
* configurable request timeout
* pagination
* filtering
* graceful retries for temporary failures
* retry backoff
* HTTP 429 handling where applicable
* HTTP 5xx handling
* connection failures
* malformed JSON
* API version/schema differences
* detailed but secret-safe errors
* connection test
* API status/version detection where supported

Use the Laravel HTTP client or another dependency already suitable for the LibreNMS environment.

Do not add large unnecessary dependencies.

## Required API functionality

Support retrieving enough information for:

### Devices

* NetBox device ID
* name
* display name
* status
* device role
* site
* location
* tenant
* manufacturer
* device type/model
* platform
* serial number
* asset tag
* rack
* rack position
* primary IPv4
* primary IPv6
* out-of-band IP if available
* tags
* custom fields
* NetBox object URL/reference
* last updated timestamp where available

### Interfaces

* NetBox interface ID
* parent device
* name
* label
* description
* enabled state
* type
* configured speed
* MTU
* interface mode
* untagged VLAN
* tagged VLANs
* relevant IP addresses
* VRF where applicable
* tags
* custom fields
* cable/connection information
* remote endpoint where available
* last updated timestamp

### Connections

Resolve, where supported:

```text
Local device
Local interface
      │
      │ cable
      ▼
Remote interface
Remote device
```

Display:

* remote device
* remote interface
* remote site/location
* cable label/ID
* cable status/type where meaningful

Handle connections to objects other than a normal device interface gracefully.

Examples may include:

* front ports
* rear ports
* circuit terminations
* patch panels
* other supported NetBox termination types

Never assume every cable ends directly on another interface.

### Circuits

Where the interface/physical termination can be reliably correlated with a NetBox circuit, retrieve useful context such as:

* circuit ID/CID
* provider
* type
* status
* tenant
* committed rate if provided
* description
* termination information

Circuit support should degrade gracefully if no circuit relationship exists.

---

# 6. API Compatibility Strategy

Do not design the plugin around only one exact NetBox point release unless unavoidable.

Create an adapter/normalization layer between NetBox JSON and internal DTOs.

For example:

```text
Raw NetBox API
       │
       ▼
NetBoxDeviceNormalizer
       │
       ▼
NetBoxDeviceDTO
```

and:

```text
Raw interface response
       │
       ▼
NetBoxInterfaceNormalizer
       │
       ▼
NetBoxInterfaceDTO
```

UI code must not directly parse arbitrary NetBox JSON.

This isolates API schema changes from the rest of the plugin.

Where API fields differ across versions:

* feature-detect where reasonable
* tolerate missing optional fields
* record unsupported features
* do not crash
* expose compatibility information on the plugin status page

---

# 7. Database Migrations

Create versioned plugin-owned migrations.

Do not modify LibreNMS core schema.

Use a consistent table prefix such as:

`netbox_context_`

Implement at minimum the following concepts.

## Device mappings

Suggested table:

`netbox_context_device_mappings`

Fields approximately:

```text
id
device_id
netbox_device_id
match_method
match_confidence
is_manual
is_locked
match_reason
last_verified_at
created_at
updated_at
```

Requirements:

* `device_id` indexed and normally unique
* `netbox_device_id` indexed
* foreign key usage only if appropriate and safe with LibreNMS plugin conventions
* manual mappings must never be overwritten by automatic matching
* locked mappings must never be automatically remapped

---

## Interface mappings

Suggested:

`netbox_context_interface_mappings`

Fields:

```text
id
port_id
device_id
netbox_interface_id
netbox_device_id
match_method
match_confidence
is_manual
is_locked
match_reason
last_verified_at
created_at
updated_at
```

Indexes should support efficient lookup by:

* LibreNMS `port_id`
* NetBox interface ID
* LibreNMS device
* NetBox device

---

## Cached devices

Suggested:

`netbox_context_devices`

Store normalized data.

Example fields:

```text
netbox_device_id
name
display_name
status
role_name
site_name
location_name
tenant_name
manufacturer
device_type
platform
serial
asset_tag
rack_name
rack_position
primary_ip4
primary_ip6
oob_ip
tags_json
custom_fields_json
netbox_url
netbox_last_updated_at
fetched_at
last_seen_sync_id
is_stale
created_at
updated_at
```

Use sensible lengths and types.

Do not store huge unnecessary copies of every API response.

A small optional metadata/raw JSON column may be used only if clearly justified.

---

## Cached interfaces

Suggested:

`netbox_context_interfaces`

Example:

```text
netbox_interface_id
netbox_device_id
name
label
description
enabled
type
speed
mtu
mode
untagged_vlan_json
tagged_vlans_json
ip_addresses_json
vrf_json
tags_json
custom_fields_json
connection_json
cable_json
netbox_last_updated_at
fetched_at
last_seen_sync_id
is_stale
created_at
updated_at
```

Use a 64-bit integer type for interface speeds where appropriate.

---

## Circuits

If circuit data is implemented as a separate cache:

`netbox_context_circuits`

Store only the information actually required for display/correlation.

---

## Sync runs

Create:

`netbox_context_sync_runs`

Example:

```text
id
sync_type
started_at
completed_at
status
objects_requested
objects_updated
objects_unchanged
objects_stale
objects_failed
duration_ms
error_summary
created_at
updated_at
```

This table is important for NOC troubleshooting.

---

# 8. Migration Safety

Migrations must be:

* idempotent where appropriate
* forward-safe
* compatible with supported LibreNMS database engines
* non-destructive during normal upgrades
* efficient on large installations

Never drop user mapping data merely because a NetBox object temporarily disappears.

Do not automatically destroy manual mapping information.

Document migration behavior.

---

# 9. Synchronization and Caching

The plugin must be designed for large-scale installations.

Do not perform an API request for each interface during normal page rendering.

Implement scheduled synchronization.

Suggested default:

```text
Devices:        every 5 minutes
Interfaces:     every 10-15 minutes
Connections:    with interface sync
Circuits:       every 15-30 minutes
```

These must be configurable.

If current LibreNMS/Laravel package architecture provides an appropriate scheduler registration mechanism, use it.

Otherwise provide documented commands that can safely be run by the LibreNMS scheduler/cron.

Create commands similar to:

```text
netbox-context:test
netbox-context:sync
netbox-context:sync --devices
netbox-context:sync --interfaces
netbox-context:sync --circuits
netbox-context:sync --full
netbox-context:match
netbox-context:status
```

Use the actual command registration conventions supported by the installed LibreNMS version.

## Synchronization rules

Use:

* pagination
* chunked database operations
* bulk upserts where practical
* transactions where appropriate
* bounded memory usage
* source hashes/change detection to avoid pointless updates
* database indexes

Never load hundreds of thousands of interface records into memory unnecessarily.

Process them in pages/chunks.

---

# 10. Cache Staleness

Every cached object must have a meaningful freshness timestamp.

If NetBox becomes unavailable:

* keep displaying cached context
* prominently display the cache age
* mark context as stale after a configurable threshold
* do not break LibreNMS pages

Example:

```text
⚠ NetBox data is stale
Last successful synchronization: 47 minutes ago
```

Only mark missing objects as stale/deleted after a **successfully completed authoritative sync**.

If a sync fails halfway through, do not conclude that all objects not returned are deleted.

This is critical.

---

# 11. Device Matching Algorithm

Implement device matching as a dedicated service.

Example:

`DeviceMatcher`

Never put matching logic in Blade templates.

Matching order:

## Step 1 — Existing persisted mapping

If:

```text
LibreNMS device_id → NetBox device ID
```

already exists and remains valid, use it.

This is the preferred path.

---

## Step 2 — Manual mapping

A manually configured mapping overrides all automatic logic.

Manual mappings should support:

```text
LibreNMS Device
        ↕
NetBox Device
```

They should be editable from an administrative plugin page.

---

## Step 3 — Exact hostname/name match

Compare:

```text
LibreNMS hostname
NetBox device.name
```

Normalize safely:

* trim whitespace
* case-insensitive comparison
* normalized trailing dots
* canonical hostname representation

Do not broadly mutate arbitrary names.

---

## Step 4 — FQDN/short hostname

Optionally compare:

```text
router01.example.net
router01
```

but only accept the match if it is unique.

If several NetBox devices could match:

**do not select one automatically.**

Record the mapping as ambiguous.

---

## Step 5 — Management/primary IP

Compare LibreNMS management address against:

* NetBox primary IPv4
* NetBox primary IPv6

Canonicalize IP addresses correctly.

Strip NetBox CIDR prefix when comparing host addresses.

Handle IPv6 canonicalization.

Do not rely on DNS lookups to determine identity.

---

## Optional additional methods

Additional matching signals may be added only where reliable, such as serial number.

They must:

* be configurable
* have lower priority than persisted/manual mappings
* require uniqueness
* clearly record why a match was accepted

---

# 12. Match Confidence

Record a confidence level or score.

Example:

```text
100  manual mapping
100  persisted verified mapping
95   exact hostname
90   exact management IP
80   unique short hostname
```

The exact values may be adjusted, but document them.

Store:

* match method
* confidence
* reason

Example:

```text
Method: exact_hostname
Confidence: 95
Reason: LibreNMS hostname exactly matches NetBox device.name
```

---

# 13. Ambiguous Device Matches

Never silently guess.

Example:

```text
⚠ NetBox match ambiguous

LibreNMS:
sw01

Possible NetBox matches:
sw01.site-a.example.net
sw01.site-b.example.net
```

Provide an administrator option to manually select the correct object.

---

# 14. Interface Matching Algorithm

Create a dedicated:

`InterfaceMatcher`

The parent device must first be known.

Never match interfaces across unrelated devices.

Matching priority:

## 1. Existing persisted mapping

```text
LibreNMS port_id
        ↕
NetBox interface ID
```

## 2. Manual mapping

Manual mappings override automatic matching.

## 3. Exact interface name

Compare:

```text
LibreNMS ifName
NetBox interface.name
```

Case-insensitively after safe normalization.

## 4. Configurable interface name normalization

Support well-defined vendor abbreviation normalization when enabled.

For example, equivalent long/short interface type names may be normalized.

Do not implement dangerous substring/fuzzy matching.

A normalized match must still be unique on the device.

Example concept:

```text
TenGigabitEthernet1/1/1
Te1/1/1
```

Do not assume a fixed abbreviation table is universally correct.

Create a tested normalization layer with vendor-specific mappings that can be extended.

## 5. Optional additional unique signals

Only add other signals if the current NetBox and LibreNMS schemas expose stable, trustworthy identifiers.

Never match ports solely because descriptions happen to look similar.

---

# 15. Interface Mapping States

Support:

```text
MATCHED
UNMATCHED
AMBIGUOUS
MANUAL
STALE
```

Persist mapping state.

The UI should distinguish them clearly.

---

# 16. Comparison Engine

Create:

`ComparisonService`

It compares NetBox intent against LibreNMS observed state.

Comparison logic must be independent from the UI.

Create structured comparison results such as:

```php
ComparisonResult {
    field
    netboxValue
    libreNmsValue
    status
    severity
    message
}
```

Possible status values:

```text
MATCH
MISMATCH
UNKNOWN
NOT_APPLICABLE
```

---

# 17. Device Comparison

Where meaningful, compare:

* hostname/name
* management/primary IP
* serial number
* hardware model
* platform/OS

Be careful about manufacturer/model naming differences.

Do not flag harmless formatting differences as critical.

Allow normalization where safe.

---

# 18. Interface Comparison

At minimum compare where data exists:

### Speed

Example:

```text
NetBox intended speed: 10 Gbps
LibreNMS observed:      1 Gbps

⚠ SPEED MISMATCH
```

Normalize all speeds into a common unit before comparing.

Handle:

* null/unknown speed
* auto-negotiated values
* LAG speeds
* very high-speed interfaces
* values represented differently by each system

### MTU

Example:

```text
NetBox:    9216
LibreNMS:  1500

⚠ MTU MISMATCH
```

Only compare when both values are trustworthy.

### Description

Compare:

```text
NetBox description
LibreNMS ifAlias / relevant description source
```

Provide configurable normalization:

* trim whitespace
* optionally collapse repeated whitespace
* optionally case-insensitive

Do not strip meaningful content.

### Administrative intent

If NetBox indicates an interface is enabled but LibreNMS reports administratively disabled, show this as contextual information.

Do not automatically interpret every operationally-down interface as an intent mismatch.

`oper down` is different from `admin down`.

---

# 19. Device Overview Hook

Implement a proper LibreNMS Device Overview plugin hook.

The hook must display a panel similar to:

```text
┌─────────────── NetBox Device Context ────────────────┐
│ NetBox status       ● Active                         │
│ Site                Haugesund                       │
│ Location            HGS Sentrum                     │
│ Device role         Aggregation Switch              │
│ Tenant              HK Fiber                        │
│                                                     │
│ Manufacturer        Cisco                           │
│ Model               C9300L-24P-4G                   │
│ Serial              FCW12345678                     │
│ Asset tag           HK-00421                        │
│                                                     │
│ Rack                HGS-R01                         │
│ Position            U32                             │
│ Primary IP          10.20.40.12                     │
│ OOB IP              10.250.40.12                    │
│ Platform            IOS-XE                          │
│                                                     │
│ Tags                access, critical                │
│                                                     │
│ Last NetBox sync    09:51:23                        │
│                                    [Open in NetBox] │
└─────────────────────────────────────────────────────┘
```

Only display values that exist.

Do not fill the UI with empty rows.

---

# 20. Device Consistency Section

Include:

```text
NetBox ↔ LibreNMS

Hostname            ✓
Management IP       ✓
Hardware model      ✓
Serial number       ✓
Platform            ⚠
```

Mismatch details should be understandable.

Example:

```text
⚠ Platform differs

NetBox:
Cisco IOS

LibreNMS:
IOS-XE
```

Allow benign known normalization rules to avoid noisy alerts.

---

# 21. NetBox Custom Fields

NetBox custom fields are important in this environment.

The plugin must support displaying selected custom fields for:

* devices
* interfaces

Do not hard-code field names.

Fetch available custom field data dynamically from NetBox objects and provide settings that determine which fields are displayed.

Example configuration:

```text
Device custom fields

☑ customer
☑ partner
☑ service_id
☑ criticality
☑ maintenance_group
☐ purchase_order
```

The UI could display:

```text
CUSTOM DATA

Partner             Eviny
Service ID          EV-102923
Criticality         High
Maintenance group   Etne
```

Gracefully format:

* strings
* numbers
* booleans
* lists
* object references
* URLs
* null values

Never render raw HTML supplied by NetBox.

---

# 22. Port Tab Hook

Create a NetBox Context tab/plugin view for LibreNMS ports.

Example:

```text
┌────────────── NetBox Interface Context ──────────────┐
│ NetBox interface   TenGigabitEthernet1/1/1           │
│ Description        UPLINK - HGS-ACCESS-042           │
│ Type               10GBASE-X SFP+                    │
│ Configured speed   10 Gbps                           │
│ MTU                9216                              │
│ Enabled            Yes                               │
│                                                     │
│ Mode               Tagged                            │
│ Untagged VLAN      --                                │
│ Tagged VLANs       100, 210, 300, 4010               │
│                                                     │
│ IP Addresses       --                                │
│ VRF                --                                │
│                                                     │
│ CONNECTION                                          │
│ Remote device      hgs-access-042                    │
│ Remote interface   Te1/1/2                           │
│ Remote site        Haugesund Sentrum                 │
│ Cable              FO-HGS-004821                     │
│                                                     │
│ CIRCUIT                                             │
│ Circuit ID         HKF-38291                         │
│ Provider           HK Fiber                          │
│                                                     │
│                                    [Open in NetBox] │
└─────────────────────────────────────────────────────┘
```

Use the actual LibreNMS Port Tab hook conventions discovered earlier.

---

# 23. Interface Comparison UI

Show a clear comparison table:

```text
CONFIGURATION COMPARISON

Field          NetBox             LibreNMS         Result
-----------------------------------------------------------
Speed          10 Gbps            10 Gbps          ✓
MTU            9216               9216             ✓
Description    HK_FIBER_01        HK_FIBER_01      ✓
Admin state    Enabled            Enabled           ✓
```

For problems:

```text
⚠ SPEED MISMATCH

NetBox:
10 Gbps

LibreNMS:
1 Gbps
```

Do not overuse alarming colors.

Use LibreNMS-native styling/components as much as practical so the plugin looks like part of LibreNMS.

---

# 24. Physical Connection Display

For a directly connected remote device/interface, show:

```text
hgs-core-01
Te1/1/1
    │
    │ FO-HGS-004821
    ▼
Te1/1/2
hgs-access-042
```

Use text/HTML/CSS only as necessary.

Do not introduce a large graph visualization dependency just for this.

If the endpoint cannot be resolved:

```text
Connection documented in NetBox
Remote termination type: Rear Port
Remote endpoint: ODF-01 / Port 18
```

Do not pretend it is a device interface.

---

# 25. Missing Documentation States

Make useful states for:

### LibreNMS device has no NetBox match

```text
⚠ Device not matched to NetBox
```

Provide diagnostic information:

```text
Hostname checked: hgs-sw-021
Management IP:    10.20.21.12
```

### LibreNMS interface missing from NetBox

```text
⚠ Interface not documented in NetBox

LibreNMS:
Te1/1/4
```

### Ambiguous

```text
⚠ Multiple possible NetBox interfaces found.
Manual mapping required.
```

Do not make these PHP errors or blank panels.

---

# 26. Administrative Settings Page

Implement a settings page accessible only to authorized administrators.

Sections:

## NetBox Connection

```text
NetBox URL
API Token
Verify TLS
Connection timeout
Request timeout

[Test Connection]
```

## Synchronization

```text
Device sync interval
Interface sync interval
Circuit sync interval
Stale threshold
Batch/chunk size
```

## Matching

```text
☑ Match device by hostname
☑ Match device by primary IP
☑ Allow unique short-hostname fallback
☐ Allow serial-number fallback

☑ Exact interface name
☑ Enable vendor interface name normalization
```

## Display

```text
☑ Device Context Panel
☑ Device consistency comparison
☑ Interface context
☑ Interface comparison
☑ Connection information
☑ VLAN information
☑ Circuit information
☑ Custom fields
```

## Custom Fields

Allow selection of NetBox custom fields to display.

## Mapping

Provide administrative pages for:

* unmatched devices
* ambiguous devices
* manual device mappings
* unmatched interfaces
* ambiguous interfaces
* manual interface mappings

---

# 27. Credentials and Secret Storage

Security is mandatory.

Preferred API token resolution order:

1. environment variable
2. securely encrypted plugin configuration

Example environment option:

```text
NETBOX_CONTEXT_URL=
NETBOX_CONTEXT_API_TOKEN=
```

If the token is stored using LibreNMS/Laravel configuration:

* encrypt it at rest using an appropriate framework encryption facility
* never store it plaintext if avoidable
* never return the full token to the browser after saving
* show only something such as:

```text
•••••••••••••••• configured
```

An empty token form field during settings update must mean:

**preserve the current token**

not:

**delete it**

Provide an explicit Remove/Replace Secret action if appropriate.

---

# 28. NetBox Token Permissions

The plugin should only require **read-only NetBox permissions** for normal operation.

Document which NetBox object types/endpoints need read access.

Do not require write permissions.

Future write-back capabilities are explicitly out of scope.

---

# 29. TLS and HTTP Security

Requirements:

* TLS verification enabled by default
* administrators may disable verification only with an explicit warning
* allow only `http` and `https` schemes
* reject embedded credentials in the configured URL
* do not allow arbitrary request URLs supplied from browser parameters
* API requests must always be constructed against the configured NetBox base URL
* do not forward API tokens across redirects to a different host
* apply sane redirect limits
* apply connect/read timeouts

Private RFC1918 URLs must remain possible because NetBox may legitimately exist on an internal network.

Therefore do not implement simplistic SSRF protection that blocks all private addresses.

Instead ensure users cannot use non-admin request parameters to choose arbitrary API destinations.

---

# 30. Web Security

All plugin routes must use appropriate LibreNMS/Laravel authentication and authorization.

Requirements:

* honor existing LibreNMS device permissions
* an ordinary user must not gain visibility into a device through this plugin if LibreNMS itself denies that user access
* settings/admin routes require administrator permissions
* mapping changes require administrator permissions
* use CSRF protection for state-changing requests
* escape all NetBox-derived text
* never render untrusted NetBox fields as arbitrary HTML
* sanitize links
* no API token in JavaScript
* no token in HTML source
* no token in client-side API requests

All communication with NetBox should happen server-side.

---

# 31. Logging

Use appropriate LibreNMS/Laravel logging.

Log:

* synchronization start/end
* object counts
* API failures
* matching anomalies
* ambiguous matches
* cache issues
* migration problems

Never log:

* full API token
* Authorization header
* sensitive request headers

Create a secret-redaction helper if necessary.

Avoid logging every successful interface during normal synchronization.

Large networks would produce enormous logs.

Use aggregated summaries.

---

# 32. Failure Isolation

A failure in this plugin must not render the main LibreNMS device page unusable.

Wrap integration failures appropriately.

Example fallback:

```text
NetBox Context unavailable

Cached data:
Last successful sync: 08:42

NetBox API:
Connection timeout
```

Do not expose PHP stack traces to ordinary users.

---

# 33. Performance Requirements

Design for at least:

```text
5,000+ devices
250,000+ interfaces
```

without page-level API calls or N+1 database queries.

Requirements:

* indexed mappings
* paginated API access
* chunked processing
* bulk database upsert where sensible
* eager loading where appropriate
* bounded memory
* avoid expensive JSON processing repeatedly on page load
* cache prepared context where appropriate

Device Overview rendering should normally require only a small number of indexed local database queries.

Port Context rendering should normally require only a small number of indexed local queries.

---

# 34. Concurrency

Prevent two full synchronization processes from racing.

Use:

* Laravel cache locks
* database locking
* another established LibreNMS-compatible mechanism

as appropriate.

Example:

```text
netbox-context:sync --full
```

must refuse or safely skip if another full sync is already running.

Locks must expire safely if a process crashes.

---

# 35. Synchronization Failure Semantics

Distinguish:

```text
SUCCESS
PARTIAL
FAILED
```

If page 37 of 50 fails, do not mark the 13 remaining pages' objects as deleted.

Only perform authoritative missing-object reconciliation when the entire required dataset was successfully traversed.

This behavior requires tests.

---

# 36. Plugin Status Page

Create a useful diagnostic page.

Example:

```text
LibreNMS NetBox Context

NetBox
────────────────────────
URL                 https://netbox.example
Connection          ✓ OK
Version             4.x
API latency          84 ms

Synchronization
────────────────────────
Devices              ✓ 4,821
Interfaces           ✓ 183,442
Connections          ✓ 41,928

Last device sync      2m ago
Last interface sync   7m ago

Mapping
────────────────────────
Devices matched       4,793
Devices unmatched        21
Devices ambiguous         7

Interfaces matched    178,291
Interfaces unmatched    5,094
Interfaces ambiguous       57
```

Do not expose secrets.

---

# 37. Connection Test

The settings page should have a secure:

`Test NetBox Connection`

function.

It should validate:

* DNS/network connectivity
* TLS
* authentication
* API response
* compatible API
* required read permissions where feasible

Return useful diagnostics such as:

```text
✓ NetBox reachable
✓ Authentication successful
✓ Device endpoint readable
✓ Interface endpoint readable
NetBox version: ...
Latency: ...
```

Do not expose sensitive response data.

---

# 38. Tests

A serious automated test suite is mandatory.

Do not consider the project complete without tests.

Use the testing framework already used by the LibreNMS example/package architecture where appropriate.

---

# 39. Unit Tests

At minimum test:

## DeviceMatcher

* exact hostname
* hostname case difference
* trailing dot
* FQDN vs short hostname
* unique short hostname
* ambiguous short hostname
* IPv4 comparison
* CIDR stripping
* IPv6 canonicalization
* persisted mapping precedence
* manual mapping precedence
* locked mapping protection
* no false match

## InterfaceMatcher

* exact ifName
* case handling
* long/short normalization
* ambiguous normalized name
* parent-device scoping
* persisted mapping
* manual mapping
* locked mapping
* unmatched interface

## ComparisonService

* equal speed
* speed mismatch
* null speed
* high-speed interface
* MTU match/mismatch
* description normalization
* description mismatch
* admin state behavior

## NetBox normalizers

* missing optional properties
* null nested objects
* custom fields
* tags
* changed response shape
* connection endpoint types

## Security

* API token redaction
* unsafe URL scheme rejected
* token not exposed to rendered output
* settings authorization

---

# 40. API Client Tests

Use mocked HTTP responses.

Test:

* authentication header
* pagination
* timeout
* connection error
* HTTP 401
* HTTP 403
* HTTP 404
* HTTP 429
* HTTP 500
* retry behavior
* invalid JSON
* unexpected API response
* pagination termination
* redirects
* different-host redirect behavior
* empty dataset

Never require production NetBox for the ordinary test suite.

---

# 41. Synchronization Tests

Test:

### Successful full sync

Existing cache:

```text
A
B
C
```

NetBox returns:

```text
A
B
D
```

Result after completed authoritative sync:

```text
A current
B current
C stale/missing
D added
```

### Failed partial sync

If synchronization fails before completion:

**C must not be declared deleted solely because it was not encountered.**

### Recovery

After API connectivity returns, normal synchronization should recover without manual database cleanup.

---

# 42. UI Feature Tests

Test:

* Device Overview with matched NetBox object
* Device Overview without match
* Device Overview ambiguous
* Device Overview with stale cache
* Port Context matched
* Port Context unmatched
* speed mismatch
* MTU mismatch
* connection information
* circuit information
* custom fields
* authorization denied
* NetBox API unavailable while cached data exists

---

# 43. Scale/Performance Tests

Add at least a basic synthetic performance test or benchmark utility for datasets approximating:

```text
5,000 devices
250,000 interfaces
```

It does not have to be part of every CI run if expensive.

Document expected synchronization/database behavior.

Check for:

* N+1 queries
* unbounded memory growth
* obviously quadratic matching algorithms

Matching must use indexes/maps and not compare every interface to every other interface.

---

# 44. Static Analysis and Code Quality

Use the code quality tooling appropriate for the plugin and currently supported LibreNMS environment.

Examples where applicable:

* PHPUnit
* PHPStan
* Laravel Pint/code formatting
* Composer validation

When testing against a LibreNMS checkout, run LibreNMS's current development validation tooling where appropriate.

Fix warnings/errors rather than suppressing them without justification.

---

# 45. Installation

Document both development and production installation.

## Local development

Support a Composer path repository workflow compatible with the official LibreNMS package plugin model.

Document commands appropriate to the current LibreNMS version.

The expected general workflow is similar to:

```bash
cd /opt/librenms

composer config --global repositories.netbox-context \
'{"type":"path","url":"/opt/librenms-netbox-context","symlink":true}'

./lnms plugin:add <vendor>/librenms-netbox-context @dev
```

Verify the actual commands against the installed LibreNMS version before documenting them.

Do not blindly copy these commands if the current plugin manager differs.

---

# 46. Production Installation

Design the repository so it can be released through Composer/Packagist.

Example:

```bash
./lnms plugin:add <vendor>/librenms-netbox-context ^1.0
```

Document:

* package installation
* plugin enablement
* migration execution
* configuration
* initial connection test
* initial synchronization
* scheduler setup if necessary
* verification

---

# 47. LibreNMS Update Persistence

The plugin must not rely on files copied into directories that LibreNMS updates overwrite.

Verify that after normal LibreNMS maintenance/update procedures:

* Composer package remains valid
* plugin registration remains valid
* plugin database tables remain
* configuration remains
* API credentials remain
* mappings remain

Include an explicit section in README:

`LibreNMS daily.sh / upgrade persistence`

Explain how the plugin is expected to persist.

---

# 48. Upgrade Strategy

Use semantic versioning.

Example:

```text
1.0.0
1.1.0
1.2.0
2.0.0
```

All schema changes must use new migrations.

Do not tell users to manually modify existing migrations after release.

Provide:

`CHANGELOG.md`

Document:

* added features
* bug fixes
* migrations
* breaking changes
* minimum LibreNMS/PHP requirements
* NetBox compatibility information

---

# 49. Uninstall Behavior

Provide a safe uninstall strategy.

Removing/disabling the plugin should not automatically destroy cached/mapping data unless the administrator explicitly requests purge.

Document commands/process for:

```text
disable plugin
remove plugin
optionally purge plugin data
```

Never silently delete manual mappings.

---

# 50. README

Create a high-quality README containing:

1. Overview
2. Screenshots/examples
3. Architecture
4. Requirements
5. Supported LibreNMS versions
6. Supported/tested NetBox versions
7. Installation
8. Development installation
9. NetBox API token permissions
10. Configuration
11. Initial synchronization
12. Scheduler
13. Device matching
14. Interface matching
15. Manual mappings
16. Device Context panel
17. Interface Context tab
18. Custom fields
19. Cache/staleness behavior
20. Troubleshooting
21. Performance considerations
22. Security
23. Upgrade procedure
24. Uninstall procedure
25. LibreNMS update persistence

---

# 51. Initial Scope Boundaries

The following are NOT required for v1 unless needed internally:

* modifying NetBox objects
* modifying LibreNMS devices based on NetBox
* automatic LibreNMS device creation
* automatic deletion
* alert suppression
* topology map
* customer impact calculations
* NetBox webhook receiver
* bidirectional synchronization

Design clean interfaces that could allow future expansion, but do not let those features delay the core plugin.

Version 1 should be an excellent **read-only context and comparison integration**.

---

# 52. Future Extensibility

Keep the architecture capable of later supporting:

```text
NetBox Context
      │
      ├── IAPM alert enrichment
      ├── Customer Impact
      ├── Monitoring Coverage Audit
      ├── Network topology
      ├── circuit impact
      ├── partner/customer impact
      └── maintenance synchronization
```

Therefore make the core correlation services reusable.

Do not put all functionality inside controllers or Blade templates.

Other plugins should eventually be able to query a clean service such as:

```php
$context = $netBoxContext->forDevice($device);
```

and:

```php
$context = $netBoxContext->forPort($port);
```

Potential public interfaces:

```php
DeviceContextProviderInterface
InterfaceContextProviderInterface
DeviceMappingRepositoryInterface
InterfaceMappingRepositoryInterface
```

Do not prematurely create an overly complicated SDK, but maintain clean service boundaries.

---

# 53. Observability

Expose meaningful operational information.

Examples:

* sync duration
* API latency
* last successful sync
* objects processed
* API failures
* matches created
* ambiguous matches
* stale records

Where appropriate log aggregate metrics such as:

```text
NetBox interface sync completed
duration=18.4s
objects=183442
updated=421
unchanged=182997
errors=24
```

Avoid excessive per-object logging.

---

# 54. UI Quality

The plugin should visually match LibreNMS.

Requirements:

* responsive
* clean Bootstrap/LibreNMS-style panels/cards
* accessible labels
* clear status indicators
* no giant custom frontend framework
* no React/Vue dependency solely for this plugin unless the current LibreNMS architecture strongly justifies it
* no page reload failures when optional NetBox data is absent

Use icons/colors sparingly.

Suggested semantic indicators:

```text
✓ Match
⚠ Mismatch
— Unknown
● Active
```

Do not depend solely on color to communicate state.

---

# 55. Example Final Device Experience

LibreNMS:

```text
hgs-core-01
════════════════════════════════════════

Status:      UP
Uptime:      281 days
CPU:         18%
Memory:      47%

NETBOX DEVICE CONTEXT
────────────────────────────────────────
Status:      Active
Site:        Haugesund
Role:        Core
Rack:        HGS-R01 / U32
Tenant:      HK Fiber
Asset:       HK-00421
Primary IP:  10.20.40.12
OOB IP:      10.250.40.12

CONSISTENCY
────────────────────────────────────────
Hostname              ✓
Management IP         ✓
Serial                 ✓
Hardware               ✓
Platform               ⚠

Last NetBox sync: 2 minutes ago
```

---

# 56. Example Final Interface Experience

LibreNMS port:

```text
Te1/1/1
```

NetBox Context:

```text
NETBOX INTERFACE CONTEXT
────────────────────────────────────────

NetBox Interface
Te1/1/1

Description:
HGS-ACCESS-042 UPLINK

Type:
10GBASE-X SFP+

Configured speed:
10 Gbps

MTU:
9216

Mode:
Tagged

Tagged VLANs:
100
210
300
4010

CONNECTION
────────────────────────────────────────

hgs-core-01 / Te1/1/1
          │
          │ FO-HGS-004821
          ▼
hgs-access-042 / Te1/1/2

Remote site:
Haugesund Sentrum

CONFIGURATION COMPARISON
────────────────────────────────────────

Field         NetBox        LibreNMS       Result
Speed         10 Gbps       10 Gbps        ✓
MTU           9216          9216           ✓
Description   HGS-UPLINK    HGS-UPLINK     ✓
Admin State   Enabled       Enabled        ✓

Last NetBox sync:
2 minutes ago
```

---

# 57. Development Process

Work systematically.

## Phase 1 — Research

Inspect:

* LibreNMS version
* plugin architecture
* relevant models
* hooks
* package example
* tests
* authorization system

Create a concise internal architecture plan.

Then proceed directly to implementation.

Do not stop merely because planning is complete.

---

## Phase 2 — Package Skeleton

Create:

* Composer metadata
* service provider
* config
* routes
* migrations
* models
* hooks
* views
* test structure

Verify LibreNMS loads the plugin.

---

## Phase 3 — NetBox Client

Implement:

* connection
* authentication
* pagination
* error handling
* normalization
* connection test

Write tests before proceeding.

---

## Phase 4 — Cache and Sync

Implement:

* cache models
* synchronization
* safe reconciliation
* sync locking
* stale logic
* status information

Test partial failures.

---

## Phase 5 — Matching

Implement:

* device matcher
* interface matcher
* mappings
* ambiguity handling
* manual mappings
* confidence/reason storage

Add extensive tests.

---

## Phase 6 — Device Context

Implement:

* Device Overview hook
* context service
* comparison
* custom fields
* stale display
* Open in NetBox

---

## Phase 7 — Interface Context

Implement:

* Port Tab hook
* interface details
* comparison
* VLAN/IP information
* physical connection
* circuit context
* custom fields

---

## Phase 8 — Administration

Implement:

* settings
* secret handling
* connection test
* sync status
* mapping management
* unmatched/ambiguous lists

---

## Phase 9 — Hardening

Review:

* authorization
* CSRF
* XSS
* secret leakage
* logging
* SSRF-related concerns
* API failures
* concurrency
* database performance
* N+1 queries

---

## Phase 10 — Documentation and Release

Complete:

* README
* CHANGELOG
* installation instructions
* upgrade instructions
* test instructions
* release metadata

---

# 58. Definition of Done

Do not declare the implementation complete until all of the following are true:

* [ ] Plugin installs without modifying LibreNMS core
* [ ] Plugin survives LibreNMS update mechanisms
* [ ] Migrations install successfully
* [ ] NetBox credentials can be configured securely
* [ ] Connection test works
* [ ] NetBox devices synchronize
* [ ] NetBox interfaces synchronize
* [ ] Synchronization is paginated
* [ ] Synchronization handles partial failure safely
* [ ] Cache staleness works
* [ ] Device automatic matching works
* [ ] Device ambiguous matching works
* [ ] Device manual mapping works
* [ ] Interface automatic matching works
* [ ] Interface ambiguous matching works
* [ ] Interface manual mapping works
* [ ] Device Overview panel works
* [ ] Port Context tab works
* [ ] Physical connection data works where available
* [ ] Circuit context works where available
* [ ] Custom field display works
* [ ] Device comparisons work
* [ ] Interface speed comparison works
* [ ] MTU comparison works
* [ ] Description comparison works
* [ ] Missing NetBox objects are handled gracefully
* [ ] NetBox outage does not break LibreNMS
* [ ] API token never appears in logs/UI
* [ ] Admin routes are protected
* [ ] Device authorization is respected
* [ ] Automated tests pass
* [ ] Static analysis/linting passes
* [ ] No obvious N+1 queries
* [ ] README is complete
* [ ] Upgrade process is documented
* [ ] Uninstall behavior is documented

---

# 59. Final Code Review

Before finishing, perform a complete end-to-end review of your own implementation.

Look specifically for:

* incorrect LibreNMS API assumptions
* incorrect NetBox API assumptions
* N+1 database queries
* API requests occurring during ordinary page rendering
* lost mappings during sync
* unsafe stale-record reconciliation
* race conditions
* plaintext tokens
* leaked Authorization headers
* XSS from NetBox fields
* missing authorization
* direct core modifications
* brittle path assumptions
* `daily.sh` persistence issues
* schema migration issues
* large-memory synchronization behavior
* unhandled null NetBox values
* ambiguous automatic matches
* incorrect speed conversions

Fix all issues found.

---

# 60. Final Response Required From Claude Code

After implementation, provide a concise completion report containing:

## Implemented

List the major completed components.

## Architecture

Explain the primary classes/services and data flow.

## Database

List the migrations/tables created.

## Matching

Explain device and interface matching order.

## Security

Summarize credential handling and authorization.

## Tests

List test suites executed and results.

## Installation

Provide exact commands for installing the plugin into the tested LibreNMS environment.

## Configuration

Explain the required NetBox URL/token configuration.

## Verification

Provide commands and UI steps to verify:

```text
NetBox connection
Device synchronization
Interface synchronization
Device matching
Interface matching
Device Overview
Port Context
```

## Upgrade Persistence

Explicitly confirm how the implementation avoids being removed or overwritten by LibreNMS `daily.sh`/upgrade procedures.

## Remaining Limitations

List any remaining limitations honestly.

Do not say something is complete if it has not actually been implemented or tested.

---

# Core Design Principle

Throughout the implementation preserve this model:

```text
NETBOX
Source of truth / intent
        │
        │
        ▼
Device identity
Physical location
Interface configuration
Cabling
VLANs
Circuits
Ownership
Custom metadata

        +

LIBRENMS
Observed operational state
        │
        │
        ▼
Availability
Interface state
Observed speed
MTU
SNMP information
Monitoring context

        │
        ▼

LIBRENMS NETBOX CONTEXT
────────────────────────
"What is this?"
"Where is it?"
"Who owns it?"
"What should it be?"
"What is it connected to?"
"Does reality match NetBox?"
```

The plugin should make these answers immediately available to NOC engineers without forcing them to manually open and correlate LibreNMS and NetBox in separate browser tabs.
