# Module registry and the `joos_core/register_modules` hook

Extensions are separately installed plugins, so Core cannot find them with Composer. A plugin
registers its module on a WordPress action, and Core collects every registration **before** it
validates any manifest.

## Registering a module

```php
add_action('joos_core/register_modules', static function ($registrar): void {
    $registrar->register('billing', __DIR__ . '/joos-module.json');
});
```

A module hands over two things: the **key** it claims and the **path** of its `joos-module.json`.
The manifest is not read at registration. Reading and judging it is the validator's job, and it
runs after collecting, so a plugin with a bad manifest cannot stop another plugin registering.

The hook fires once per request. A second attempt to collect throws `joos.module.registry_closed`.
The catalog remembers that registry before the kernel boots. The container hash covers each
collected module's key and version, so a different active set does not reuse the compiled container.

## The pieces

| Class | Job |
|---|---|
| `Adapter\WordPress\Module\WordPressModuleHook` | The only WordPress call (`do_action`, `did_action`). Fires the hook once and returns the registry. |
| `Module\ModuleRegistrar` | What a listener receives. The only thing that can add a module. |
| `Module\ModuleRegistry` | The read-only result: `has()`, `all()`, `keys()`, `count()`. |
| `Module\ModuleRegistryValidator` | Runs `ManifestValidator` over every collected module, in registration order. |

`ModuleRegistryValidator` adds each accepted module to the `ClaimLedger` before judging the next,
so two modules claiming the same table or capability meet the collision rule. It also refuses a
manifest whose `key` is not the key it was registered under (`joos.module.malformed`).

## Duplicates (AC2)

A second registration of a key is refused at once, naming the key and both manifests:

```
Module "billing" is already registered from "/plugins/billing/joos-module.json";
"/plugins/billing-fork/joos-module.json" cannot register it again.
```

Code `joos.module.duplicate` (HTTP 409 in the catalogue). The first registration is kept.

## Read-only after boot (AC3)

It is structural, not a flag a caller could forget to check:

- `ModuleRegistry` is a `final readonly` class with no method that adds. A caller that has
  the registry has nothing to call, and writing to it raises a PHP `Error`.
- The lists `all()` and `keys()` return are copies.
- `ModuleRegistrar::close()` produces the registry and seals the registrar. A plugin that kept
  its registrar and calls `register()` afterwards gets `joos.module.registry_closed`: an
  exception, not a silent no-op. The adapter closes the registrar even when a listener throws.

## Out of scope

The manifest schema publication (Phase 5) and booting a module and recording its failure
(JOOWP-97). Validation here stops at the first refusal and lets it propagate; deciding what a
refused module means for the rest is JOOWP-97's.
