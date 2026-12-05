# Vendor prefixing

Core ships runtime dependencies into a site that may already run other plugins carrying the
same packages. Two copies of `opis/json-schema` (or a plugin running a different version of it)
cannot both own the `Opis\JsonSchema` namespace: whichever autoloader registers first wins, and
the other plugin breaks. Prefixing the vendor namespaces at build time removes that collision
and keeps the runtime free of any autoloader negotiation.

## The tool

`humbug/php-scoper` is the prefixer, pinned as a development dependency only. It was chosen over
Strauss because:

- it rewrites the abstract syntax tree (`nikic/php-parser`), so namespace declarations, `use`
  imports, fully qualified names and `::class` constants are renamed exactly and idempotently,
  without touching string literals or comments;
- it scopes into a separate output directory, leaving the development checkout untouched;
- it is a single, small dependency (no `composer/composer`, `monolog` or `flysystem`).

The prefix is Core's own namespace, `JOOservices\Core\Vendor`. Opis's three runtime packages are
mapped to it:

| Original                 | Prefixed                                        |
| ------------------------ | ----------------------------------------------- |
| `Opis\JsonSchema\`       | `JOOservices\Core\Vendor\Opis\JsonSchema\`      |
| `Opis\String\`           | `JOOservices\Core\Vendor\Opis\String\`          |
| `Opis\Uri\`              | `JOOservices\Core\Vendor\Opis\Uri\`             |

## How `src/` names the prefixed classes

Core's own source keeps the unprefixed names in the development checkout: `composer install`
provides `opis/json-schema` under `Opis\JsonSchema`, and `src/Capability/Schema/` imports it
directly, so `make lint`, the Unit suite and `make boundary` run against the real, unprefixed
packages with no shim.

The prefixing step rewrites both sides of the boundary when it produces `build/vendor-prefixed`:
the vendor namespaces are moved under `JOOservices\Core\Vendor\`, and a copy of `src/` is written
beside them with every `Opis\` reference re-pointed at the prefixed namespace. The shipped tree
therefore references `JOOservices\Core\Vendor\Opis\...`, while the development checkout keeps
referencing `Opis\...`. The single mapping above is the source of truth for both.

## The build

`make vendor-prefix` (or `php tools/vendor-prefix`) rebuilds `build/vendor-prefixed/` from
scratch, idempotently, and reports what it wrote:

- `vendor/opis/{json-schema,string,uri}/src/` — the packages, namespaces prefixed by php-scoper
  (configured in `tools/vendor-prefix-scoper.inc.php`);
- `vendor/opis/string/res/` — Opis's character-map data files, copied verbatim;
- `vendor/opis/{json-schema,string,uri}/LICENSE` and the packages' `NOTICE` files — retained;
- `src/` — Core's own source with its `Opis\` references re-pointed at the prefixed namespace;
- `autoload.php` — a small PSR-4 autoloader for the whole tree, so the prefixed code loads
  without Composer;
- `jooservices-core.php` — the plugin entry, the repository's file with its autoloader path
  re-pointed at the tree's standalone `autoload.php`;
- `NOTICE` — states that the namespaces were prefixed and where the original notices live.

`make vendor-prefix-check` (or `php tools/check-vendor-prefix`) then proves the acceptance
criteria, and `tools/vendor-prefix` runs it as the last step of every build.

## The plugin entry

`build/vendor-prefixed/` is the installable plugin directory: `jooservices-core.php` sits at its
root, and WordPress reads the same header, version and text domain it reads from the repository.
The only difference is one line. The repository requires `__DIR__ . '/vendor/autoload.php'`, which
is the development checkout; the tree requires `__DIR__ . '/autoload.php'`, the standalone
autoloader shipped beside it.

The rewrite is a step beside `tools/vendor-prefix`: `tools/vendor-prefix-entry` reads the
repository entry and writes the tree's copy. It asserts it found the exact autoloader line, that
it changed nothing else, and that the header is therefore unchanged — so a future edit to the
entry's autoloader line fails the build instead of silently producing a plugin that activates and
then does nothing at all.

## The acceptance criteria

- AC1 — no original vendor namespace remains. `tools/check-vendor-prefix` scans every file in the
  tree and fails if `Opis\` starts a namespace segment anywhere except under
  `JOOservices\Core\Vendor\`. `tests/Unit/Tools/CheckVendorPrefixTest` covers the pass case and a
  tree that still names `Opis\JsonSchema`.
- AC2 — the licence and notice files are retained and the NOTICE says so. The check fails unless
  a `LICENSE` and a `NOTICE` exist and the top-level `NOTICE` states that the namespaces were
  prefixed; the test covers the missing-licence, missing-notice and silent-notice cases.
- AC3 — the prefixer is a development dependency. The check fails if `vendor/humbug/php-scoper`
  appears in the tree, because the build scopes only `vendor/opis` and never copies the tool; the
  test covers the case where it is present.
- The tree is an installable plugin. The check fails when the tree is missing `jooservices-core.php`,
  and fails when that entry still requires `vendor/autoload.php`; `tests/Unit/Tools/CheckVendorPrefixTest`
  covers both. `tests/Integration/InstallableArtifactTest` installs the emitted directory on the
  disposable WordPress, activates it, and asserts inside that site that the kernel booted and a
  capability resolved.

`build/` is git-ignored build output; it is not committed.

## psr/container is shipped, and is not prefixed

Core's container implements `Psr\Container\ContainerInterface`, so the tree ships
`vendor/psr/container` and the standalone autoloader knows that namespace. It is **not** prefixed: a
PSR interface package is a shared contract, and prefixing it would defeat the interoperability it
exists for. Several plugins may each ship it, the interfaces being identical, so whichever loads
first serves them all.

This was not an abstraction. The container landed after the prefixing step, and the emitted plugin
then installed, activated and fatalled inside WordPress with `Interface
Psr\Container\ContainerInterface not found`, while every structural check passed. The check now
refuses a tree that does not ship it.

