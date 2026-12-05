# Abilities exposure

`JOOservices\Core\Adapter\WordPress\Abilities` registers capabilities as WordPress abilities
(WordPress 6.9 and later). The MCP surface is out of scope.

## What is exposed

A capability is registered as an ability when its contract's `AbilityExposure::enabled` is true.
It appears in `wp-abilities/v1/abilities` only when `AbilityExposure::showInRest` is also true:
WordPress lists nothing without `meta.show_in_rest`, which the JOOWP-80 spike measured on 6.9.12
and 7.1.5 (`docs/evidence/phase-0.md`, spike 3). The adapter always states `show_in_rest`
itself, so a WordPress default never decides it.

| Ability field | Source |
|---|---|
| name | `joos/<capability name with . and _ as ->-v<version>`, for example `joos/profile-get-v1` |
| input and output schema | the contract's `SchemaReference`s, read through `SchemaLoader` |
| `meta.annotations` | `SideEffectClass` and `IdempotencyRule`, see below |
| label, description | the schemas' `title` and `description` (input first), else generated from the key |
| category | `joos`, registered on `wp_abilities_api_categories_init` |

The contract has no label or description member of its own, hence the schema keywords.

| `SideEffectClass` | `readonly` | `destructive` |
|---|---|---|
| `PURE` | true | false |
| `LOCAL_WRITE` | false | false |
| `EXTERNAL`, `MIXED` | false | true |

`idempotent` is true for `PURE` and for an `IdempotencyRule::IDEMPOTENT` capability, false otherwise.
WordPress chooses the HTTP method of the run endpoint from these: GET for read-only, POST for an
update, DELETE for a destructive idempotent one.

## Per caller

WordPress lists every REST-visible ability to any caller who can `read`, and checks the ability's
permission callback only when it is run. The adapter registers each ability as a
`CallerScopedAbility`, which reports `show_in_rest` as false for a caller its permission callback
refuses. The permission callback asks the same `PolicyAuthority` the policy stage asks (a `public`
capability needs no policy), so WordPress stays the authority and no capability check is
reimplemented. The answer is computed on every read and never remembered. The list, its totals and
pages, and the single-item endpoint all follow it, and the single item answers 404, as for an
unknown ability. Running a hidden ability also answers 404.

## Registering

```php
$abilities = new WordPressAbilities(
    static fn () => $contracts,          // read when the hook fires, after modules registered theirs
    new AbilityDefinition($container->get(SchemaLoader::class)),
    $container->get(PolicyAuthority::class),
    $container->get(CapabilityDispatcher::class),
);
$abilities->listen();                    // hooks wp_abilities_api_categories_init and wp_abilities_api_init
```

`registerAbilities()` and `registerCategory()` throw `AbilityRegistrationException` outside their
hooks, and when WordPress refuses an ability or the category. WordPress itself ignores a registration
made elsewhere with a developer notice; the adapter refuses it where it is made so a missing ability is
never unexplained. Where the Abilities API is absent, `listen()` hooks nothing and returns false.

Running an ability dispatches through `CapabilityDispatcher`, the only entry a transport gets. A
refusal becomes a `WP_Error` whose code is the `joos.*` code, whose status and detail come from the
catalogue, and whose data carries one entry per field error.
