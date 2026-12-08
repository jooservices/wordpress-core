# Phase 1 evidence (JOOWP-111)

Phase 1 delivers the kernel, the capability pipeline, the module system and the data
foundation. The phase is visible by running one command:

```
tools/demo-phase1
```

It starts a disposable WordPress on a loopback port, installs Core, applies the schema,
calls Core's own capability over all three surfaces, shows a refusal as a problem document,
reads the audit rows those calls left, puts the boundary gate against a deliberate
violation, and then removes every container, volume, network and file it created and
verifies that it did.

Everything below is the output of one run, taken on 2026-12-08 01:12 UTC, on WordPress 7.1.5 with
PHP 8.5, at commit `5594f2b`. Nothing here is written by hand.

## Phase 1 delivery index

| Ticket | Delivered | Evidence |
| --- | --- | --- |
| JOOWP-85 | Version guard and safe degradation | [`src/Kernel`](../../src/Kernel) |
| JOOWP-86 | Capability contract and registry | [`src/Capability/Contract`](../../src/Capability/Contract) |
| JOOWP-87 | Compiled container loader and runtime fallback | [`src/Container`](../../src/Container) |
| JOOWP-88 | Schema loader and validator | [`src/Capability/Schema`](../../src/Capability/Schema) |
| JOOWP-90 | Middleware pipeline and stage ordering | [`src/Capability/Pipeline`](../../src/Capability/Pipeline) |
| JOOWP-91 | Module registry and the register_modules hook | [`src/Module/ModuleRegistry.php`](../../src/Module/ModuleRegistry.php) |
| JOOWP-92 | Authentication and the policy stage | [`src/Identity`](../../src/Identity) |
| JOOWP-93 | Manifest validator for ranges and collisions | [`src/Module/ManifestValidator.php`](../../src/Module/ManifestValidator.php) |
| JOOWP-94 | RFC 9457 problem responses and the error catalogue | [`src/Http/Problem`](../../src/Http/Problem) |
| JOOWP-95 | Module dependency ordering and cycle detection | [`src/Module/ModuleDependencyOrder.php`](../../src/Module/ModuleDependencyOrder.php) |
| JOOWP-96 | REST exposure adapter | [`src/Adapter/WordPress/Rest`](../../src/Adapter/WordPress/Rest) |
| JOOWP-97 | Safe module boot and failure recording | [`src/Module/SafeModuleBoot.php`](../../src/Module/SafeModuleBoot.php) |
| JOOWP-98 | Abilities exposure adapter | [`src/Adapter/WordPress/Abilities`](../../src/Adapter/WordPress/Abilities) |
| JOOWP-99 | Core tables and the dbDelta migration runner | [`src/Persistence/Migration`](../../src/Persistence/Migration) |
| JOOWP-100 | WP-CLI exposure adapter | [`src/Adapter/WordPress/Cli`](../../src/Adapter/WordPress/Cli) |
| JOOWP-101 | Schema version store and pending-migration reporting | [`src/Persistence/Migration/SchemaVersionStore.php`](../../src/Persistence/Migration/SchemaVersionStore.php) |
| JOOWP-102 | OpenAPI generator with the drift and parity gates | [`contracts/openapi.json`](../../contracts/openapi.json) |
| JOOWP-103 | Unit of work on the shared connection | [`src/Persistence/Transaction`](../../src/Persistence/Transaction) |
| JOOWP-104 | Boundary gate and architecture tests | [`tests/Architecture`](../../tests/Architecture) |
| JOOWP-105 | Repositories for the Core tables | [`src/Persistence/Repository`](../../src/Persistence/Repository) |
| JOOWP-106 | settings.get@v1, the first end-to-end capability | [`src/Settings`](../../src/Settings) |
| JOOWP-107 | Redactor and audit writing | [`src/Audit`](../../src/Audit) |
| JOOWP-172 | Capability handler and the validation and execution stages | [`src/Capability/Pipeline/CapabilityExecution.php`](../../src/Capability/Pipeline/CapabilityExecution.php) |
| JOOWP-111 | This demo and this file | [`tools/demo-phase1`](../../tools/demo-phase1) |

## AC2 — the schema advancing, before and after `wp joos core migrate`

Before:

```
Pending migrations: 2026120401_create_core_tables, 2026120801_module_state_message
Core tables present: none
```

The command:

```
Success: Applied core: 2026120401_create_core_tables, 2026120801_module_state_message.
```

After:

```
Pending migrations: none
Core tables present: wp_joos_audit, wp_joos_idempotency, wp_joos_jobs, wp_joos_module_state, wp_joos_schema_versions, wp_joos_tokens
```

## AC1 — a capability resolved from the registry by key and version

```
key: settings.get@v1
version: v1
handler: JOOservices\Core\Settings\SettingsGetHandler
input schema: schemas/settings/get-input.json
output schema: schemas/settings/get-output.json
required policy: manage_options
side effects: pure
exposed over: REST=yes, abilities=yes, wp-cli=yes
REST route: GET /wp-json/joos/v1/capabilities/settings/get/v1
```

### The same capability, answered by all three surfaces

Over REST, `REST: GET http://127.0.0.1:18487/wp-json/joos/v1/capabilities/settings/get/v1?key=blogname`:

```
{"data":{"key":"blogname","value":"Core Integration Test"},"meta":{"request_id":"67e8a4cc84d0d556edaba6a363423745"}}
```

As a WordPress ability:

```
{"key":"blogname","value":"Core Integration Test"}
```

Through WP-CLI, `wp joos core settings.get@v1 --key=blogname --format=json --user=joos-demo-4RrSUo`:

```
{
    "key": "blogname",
    "value": "Core Integration Test"
}
```

The three answers carry the same key and the same value. The REST answer also reports the
request id of its own dispatch, which is the id one of the audit rows below holds.

A command run without `--user` has no caller at all, and Core says so rather than running
as nobody:

```
{"type":"urn:joos:problem:unauthenticated","title":"Authentication required","status":401,"detail":"The request needs valid credentials.","instance":"wp joos core settings.get@v1","code":"joos.unauthenticated"}
```

## AC3 — a refusal as an RFC 9457 problem document

`siteurl` is a real option that Core does not expose, and the refusal says only that:

```
{"type":"urn:joos:problem:setting.not_exposed","title":"Setting not exposed","status":403,"detail":"Core does not answer for that setting key.","instance":"\/joos\/v1\/capabilities\/settings\/get\/v1","code":"joos.setting.not_exposed","meta":{"request_id":"689beb53f0dc82ee8725db11f889d77b"}}
```

### What those calls left in the audit table

```
capability             result                     request id                         ms
settings.get@v1        ok                         67e8a4cc84d0d556edaba6a363423745   16
settings.get@v1        ok                         29d56e4c8131dfd24d9932d8dcad78d9   0
settings.get@v1        ok                         69f2ab30d7875ec9439a5f833a4a33ad   4
settings.get@v1        joos.unauthenticated       b250d86ea818feb9d70bfabeea3c4ed4   0
settings.get@v1        joos.setting.not_exposed   689beb53f0dc82ee8725db11f889d77b   3
```

Five dispatches, five rows: three that answered, one refused for want of a caller and one
refused because the key is not exposed. Each carries the request id its answer reported and
how long it took in milliseconds.

### The boundary gate against a deliberate violation

The demo writes a class in `src/` that calls `get_bloginfo()`, runs the gate, and removes it
again:

```
The gate refused a WordPress call outside the adapter, as it must.
  11     WordPress symbol get_bloginfo is referenced outside                  
         JOOservices\Core\Adapter\WordPress; reach WordPress through a port.  
With the violation removed the gate passes again.
```

## AC4 — the site is removed and the removal is verified

```
Tearing down disposable project joos-phase1-1297363-18847.
Teardown verification: PASS (project=joos-phase1-1297363-18847; containers=none; volumes=none; networks=none; env_file=removed; loopback_port=18487 is free).
```

## Measurements from this run

| Measurement | Value |
| --- | --- |
| WordPress | 7.1.5 |
| Core tables the migration created | 6 |
| Migrations applied | 2 |
| Capabilities Core registers with no module installed | 1 (`settings.get@v1`) |
| Surfaces that answered it | 3 (REST, abilities, WP-CLI) |
| Audit rows the five calls wrote | 5 |
| Commit this run was taken on | `5594f2b` |
