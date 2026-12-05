# Container compilation

Core resolves its services from a container. Doing that by reflection on every WordPress request
is wasteful, so the agreed design compiles the container once, at build time, to a plain PHP file.
The compiled file implements `Psr\Container\ContainerInterface`, and the compiler that produced it
never ships: `symfony/dependency-injection` is a development dependency, and the only runtime
dependency the compiled file needs is `psr/container`.

The spike behind the decision (JOOWP-76, `docs/evidence/phase-0-spike-1.md`) proved that a
Symfony-compiled container runs on PHP 8.3 — but it also recorded that the dumped file still
`extends Symfony\Component\DependencyInjection\Container` and therefore still needs Symfony at
runtime. The compiler here deliberately does not use Symfony's `PhpDumper`. It uses
`ContainerBuilder` only to define and validate the graph, then writes its own self-contained file,
so the spike's runtime-Symfony caveat does not apply.

## The active module set

The hash that names the build output covers the active module set and their versions, declared in
`joos-modules.json`:

```json
{
    "modules": [
        { "name": "core", "version": "0.1.0" }
    ]
}
```

`JOOservices\Core\Container\ContainerHash::compute()` hashes that set. The hash is a function of
the set only — declaration order does not change it — so adding, removing or re-versioning a module
changes the hash and nothing else does. The kernel will compute the same hash at runtime to find
the file, which is why the algorithm lives in `src/Container/`, not in the build tool.

## The build

`make container-compile` (or `php tools/container-compile`) rebuilds `build/container-<hash>.php`
from scratch, idempotently, and reports the hash it produced:

- it reads `joos-modules.json` and computes the hash;
- it registers Core's services on a Symfony `ContainerBuilder` and `compile()`s it, which resolves
  references and rejects an invalid graph;
- it maps the compiled definitions onto a small, vendor-neutral model
  (`ServiceDefinition`, `ServiceReference`, `AliasDefinition`) and hands them to
  `JOOservices\Core\Container\ContainerCompiler`, which writes a PSR-11 class whose only imports
  are `Psr\Container\ContainerInterface` and Core's own `NotFoundException`;
- it removes any stale `container-*.php` from a previous hash and writes the new one.

The service graph Core ships with here is deliberately small — `CapabilityRegistry` and
`ProblemRenderer`, both free of external dependencies. Modules contribute their services in the
kernel story (JOOWP-87); the compiler already covers constructor injection, references, aliases,
factories, shared and non-shared services, which the kernel wiring will exercise.

## The acceptance criteria

- AC1 — the build emits `build/container-<hash>.php` where the hash covers the active module set
  and their versions. `tests/Unit/Container/ContainerHashTest` proves the hash is stable for the
  same set, independent of order, and changes when a module is added or a version bumped;
  `tools/check-container-compile` fails unless the file exists at the hash the manifest yields.
- AC2 — the compiled file executes with `psr/container` alone. `tools/check-container-compile`
  fails if the file references a `Symfony\` class, and `tools/container-compile-probe.php` loads
  the file in a separate process whose autoloader knows only `Psr\Container\` and Core's own
  source, resolves a service, and fails if any Symfony class is loaded. `symfony/dependency-injection`
  is declared in `require-dev` only, so a runtime install contains no `vendor/symfony`.
- AC3 — the build is idempotent and reports the hash. `tools/container-compile` prints the hash
  and removes stale files, and `tests/Unit/Tools/ContainerCompileToolTest` runs it twice and
  asserts the same hash and identical bytes.

`build/` is git-ignored build output; it is not committed. The runtime loader and fallback are
implemented by JOOWP-87 and documented in [kernel.md](kernel.md).

## Runtime loading and fallback

`ContainerLoader` computes the active module hash and loads only
`build/container-<current-hash>.php`. The file must declare the expected generated PSR-11 container
from that artifact. A missing file, an artifact for an older hash, an unreadable manifest, or an
unusable generated class selects `RuntimeContainer` instead.

The fallback builds the Core graph in memory and does not create or write under `build/`. Core
continues to boot and an administrator sees a warning that the container is not compiled. This is
a degraded state, not a boot error.

An artifact named for a different module hash is ignored. `ContainerHash` covers module names and
versions, so this detects changes to the active module set. The loader also compares compiled
service-id and alias-id sets with `CoreServiceGraph`; a same-hash artifact with a different set
falls back instead of failing during kernel boot. The hash cannot detect changed implementations or
arguments when ids stay the same. The release build must regenerate the artifact for those changes;
bump a module version when its hash must distinguish the new graph.
