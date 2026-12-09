# Capability contract and registry

`CapabilityContract` is the single typed definition of a capability. The registry stores contracts by their complete, versioned key, so two versions of one capability can coexist and each version retains its own schemas and policy metadata.

## Contract members

Each contract requires all eight members in its constructor:

| Member | Type | Purpose |
| --- | --- | --- |
| `key` | `CapabilityKey` | Capability name and version, rendered as `name@vN`. |
| `inputSchema` | `SchemaReference` | File name of the input JSON Schema inside the configured schema directory. |
| `outputSchema` | `SchemaReference` | File name of the output JSON Schema inside the configured schema directory. |
| `requiredPolicy` | `PolicyRequirement` | Non-empty policy identifier required to invoke the capability. |
| `sideEffectClass` | `SideEffectClass` | Closed classification of the capability's effects. |
| `transactionMode` | `TransactionMode` | Whether a transaction is unnecessary, optional, or required. |
| `idempotencyRule` | `IdempotencyRule` | Whether replay has no declared guarantee, is inherently safe, or requires a key. |
| `exposure` | `ExposureFlags` | Whether REST, Abilities, and WP-CLI may expose the capability. |

The enums currently define:

- `SideEffectClass::PURE`: no mutation; `LOCAL_WRITE`: Core-local state changes; `EXTERNAL`: an external system changes; `MIXED`: both local and external changes.
- `TransactionMode::NONE`: no transaction is required; `OPTIONAL`: execution may use a transaction; `REQUIRED`: execution must use one.
- `IdempotencyRule::NONE`: no replay guarantee is declared; `IDEMPOTENT`: repeated execution is safe; `KEY_REQUIRED`: callers must provide an idempotency key.

`ExposureFlags` has explicit `rest` and `wpCli` booleans and an `AbilityExposure` value. Abilities exposure has an `enabled` flag and a separate `showInRest` flag for the Abilities `meta.show_in_rest` intent. `showInRest` cannot be true when Abilities exposure is disabled.

## Keys and schema references

Create keys only through `CapabilityKey::fromString()`. The accepted form is a lowercase identifier beginning with a letter, with dot, underscore, or hyphen separated alphanumeric segments, followed by `@v` and a positive canonical decimal version. For example, `settings.get@v2`. Missing versions, zero, leading zeroes, malformed names, and versions that do not fit the runtime integer type are rejected with `InvalidArgumentException`. `toString()` renders the canonical form.

`SchemaReference` stores a relative file name such as `settings/get-input.json`; it rejects absolute paths, traversal segments, and ambiguous path separators. It does not embed schema JSON. Load the referenced file through the existing `SchemaLoader`:

```php
$inputSchema = $schemaLoader->load($contract->inputSchema->fileName);
$outputSchema = $schemaLoader->load($contract->outputSchema->fileName);
```

`PolicyRequirement` rejects an empty or whitespace-only identifier and preserves the supplied identifier. This contract layer does not define the policy vocabulary.

## Registering and resolving versions

```php
$registry = new CapabilityRegistry();
$registry->register($versionOne);
$registry->register($versionTwo);

$v1 = $registry->resolve(CapabilityKey::fromString('settings.get@v1'));
$v2 = $registry->resolve(CapabilityKey::fromString('settings.get@v2'));
```

Registering the same key and version twice throws `DuplicateCapabilityException`, whose `errorCode()` is `joos.capability.duplicate`. Resolving a well-formed but unregistered key throws `UnknownCapabilityException`, whose `errorCode()` is `joos.capability.unknown`. A malformed key is rejected by `CapabilityKey::fromString()` before registry lookup.

## The TypeScript client

`clients/typescript` holds `@jooservices/core-client`: one method per capability, with the types of its
input and its answer, generated from `contracts/openapi.json` by `tools/generate-client`. A hand-written
client drifts the first time a schema changes and the caller finds out at runtime, so nothing in it is
hand-written except the transport — the part that carries what no schema describes: who is asking, the
validator a conditional write is for, and the key that makes a retry recognisable.

| | |
|---|---|
| Written by | `tools/generate-client`, from the document and nothing else |
| Written to | `clients/typescript/src/generated.ts`, committed, so a reader sees what a consumer gets |
| Checked by | `make client-check`: the committed file must be what the generator writes, and two runs must write the same bytes |
| Published as | the built `dist` only; the generator is a tool of this repository and is in no published artifact |

A schema that names no type is written as `unknown` rather than guessed at: a type that claimed more than
the schema says would let a caller send what Core refuses and the compiler would not say a word.
