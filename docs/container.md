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

`JOOservices\Core\Container\ContainerHash::compute()` hashes that set, then the key and version of
every module active on the site. The hash is a function of the set only — declaration order does
not change it — so adding, removing or re-versioning a module changes the hash and nothing else
does. With no active module the hash is the manifest alone, which is what `tools/container-compile`
computes. A running site passes the modules plugins registered on `joos_core/register_modules`.
The kernel computes the same hash to find the file, which is why the algorithm lives in
`src/Container/`, not in the build tool.

An active module may ship `joos-services.php` beside its manifest, returning a list of
`ServiceDefinition`. Those services join the graph. A definition that reuses a Core service id,
or repeats an id, is left out. Services are not a manifest field, so `joos-module.json` is unchanged.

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

`ContainerLoader` computes the hash of the manifest plus the active modules and loads only
`build/container-<current-hash>.php`. The file must declare the expected generated PSR-11 container
from that artifact, including the services those modules add. A missing file, an artifact for
another hash, an unreadable manifest, or an unusable generated class selects `RuntimeContainer`
instead.

The fallback builds the same graph in memory, Core's services plus the active modules' services,
and does not create or write under `build/`. Core continues to boot and an administrator sees a
warning that the container is not compiled. This is a degraded state, not a boot error.

Activating or deactivating a module changes the hash, so the artifact that was current is no longer
loaded and the request falls back. `wp joos core container:warm` compiles the graph for the modules
active on that request, writes `build/container-<hash>.php`, removes an artifact left by a previous
module set, and prints the hash. The next request loads that file.

An artifact named for a different module hash is ignored. `ContainerHash` covers the manifest and
each active module's key and version. The loader also compares compiled service-id and alias-id sets
with the graph it would build, so a same-hash artifact with a different set falls back. The hash
cannot detect changed implementations or arguments when ids and versions stay the same. Regenerate
the artifact for those changes; bump a module version when the hash must distinguish the new graph.
