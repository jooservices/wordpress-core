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

## Reading the registry: `capability.list@v1`

The registry is readable as an operation of its own, so a screen or a generic runner is built from the
contract of the running site instead of from a copy of it. It is the registry of that process, so a module
that registered a capability is listed beside Core's own without anything else being told.

| | |
|---|---|
| Policy | `manage_options`: the list says which operations exist and what each one needs |
| Side effect | `PURE`: it reads the registry and runs nothing |
| Paging | by cursor, 20 entries by default and 50 at most, ordered by the key. The registry answers in registration order, which depends on which areas and modules booted first, so the page is ordered and walked by the same comparison |
| Exposure | REST, Abilities and WP-CLI, like every other read |

Each entry carries the key and the version inside it, the policy, the side-effect class, where the
capability is exposed, and one flag for each cross-cutting rule — `paginated`, `conditional_write`,
`rate_limited`. The flags say that a rule applies, which is what a caller has to handle: a page carries a
cursor, a write needs `If-Match`, a call may be refused as too frequent. The numbers behind them stay
Core's to change.

`input_schema` and `output_schema` are the JSON Schema documents themselves, read through
`SchemaLoader::document()` — the same file, resolved the same way, that the validation stage judges a call
by. A description cannot drift from what the input is validated against, because there is only one reader:
`tests/Integration/CapabilityListTest.php` compares every document the capability answers with the file it
names itself, and compares the set of keys with the operations in `contracts/openapi.json`.

A note on the name: `capability.list@v1` lists Core's own capability contracts. `capability.effective@v1`,
`capability.grant@v1` and `capability.revoke@v1` are about WordPress capabilities — what a user may do.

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
| Proved by | `make client-suite`: it builds the client, type-checks it with its suite and calls every generated method against a disposable site |

A schema that names no type is written as `unknown` rather than guessed at: a type that claimed more than
the schema says would let a caller send what Core refuses and the compiler would not say a word.

Every relative import carries its `.js` extension, because Node resolves a specifier literally: an
extensionless one compiles, passes every check and then fails to load, which is a package no consumer can
import. The suite holds that rule by loading `dist` rather than the sources.

### What the suite proves

| | |
|---|---|
| Every method runs | `clients/typescript/tests/capabilities.test.ts` calls every one of them and reads each answer as the type the client declares; a last test fails when a method of `CoreClient` was never called, so a capability cannot be added and left unexercised |
| The quality layer works through the client | `tests/quality.test.ts` walks every page with the cursor the page before answered, writes against the validator a read reported and is refused with a stale one, and retries a write under one `Idempotency-Key` |
| A token is used as a caller | the suite issues one scoped to `settings.get@v1`, reads with it, is refused `joos.token.out_of_scope` on a capability it does not name, revokes it, and is refused `joos.unauthenticated` on the very next request |
| A wrong call does not compile | `tests/package.test.ts` compiles a deliberate type error on its own and requires the compiler to refuse it |
| A broken client cannot merge | the CI job `TypeScript client (build, type-check and suite)` is in the quality gate |

The validator of a read reaches a caller through `CoreResponseMeta`: a caller hands an empty object in as
`request.meta` and reads its `etag` afterwards. A result says nothing about the headers it arrived with, and
without that there is no way to make a conditional write through this client at all.

### How it is released

| | |
|---|---|
| Version | the Core version it was generated from: `@jooservices/core-client@X.Y.Z` speaks to Core X.Y.Z, written by `tools/client-version --write` from the plugin header and checked by `make client-check` |
| Read at runtime | `CORE_VERSION`, exported by the package, so a consumer can say which Core it is talking to |
| Packed by | `tools/client-pack`, which is what a publish ships: the built client, its types, the readme and the manifest, and nothing of this repository |
| Proved by | `tools/client-consumer-smoke`: the tarball installed in an empty project outside this checkout, importing the package by name and reading one setting from a disposable site |
| Published by | `.github/workflows/release-client.yml`, on `workflow_dispatch` only and with its `publish` input off by default, so publishing is an act and never a side effect of merging |
| Notes | `tools/client-release-notes`, which names the operations added, removed and changed by reading the two generated modules |

The contents of the package are asserted in `tests/package.test.ts`, so a file added to it fails the client
job; what the release measured is in [`evidence/client-package.md`](evidence/client-package.md).

Two behaviours of a site with no persistent object cache are worth knowing, because the suite asserts them
rather than working around them: a cache entry lives only for the request that wrote it, so a later read
answers a value of `null`; and `cache.flush@v1` is off on a shipped site, so it answers
`joos.cache.flush_disabled` — which the client reports as a `CoreError` carrying the problem document.
