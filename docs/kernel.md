# Kernel boot

The plugin bootstrap collects modules on `joos_core/register_modules`, then calls `Kernel::boot()`
on `plugins_loaded`. The hook can fire only once, so the collection runs first and the boot reads
what it remembered. Boot is idempotent: the first call loads the service container and registers
the host integrations; later calls return without registering them again.

## Container selection

`ContainerLoader` reads the module manifest and the active modules collected before boot, and
computes their hash. If the matching `build/container-<hash>.php` exists and declares the expected
PSR-11 container, Core loads it. Otherwise Core builds that same graph in memory, including services
the active modules added. It does not create or write a build directory, so a read-only site can
still boot. `wp joos core container:warm` is what writes the artifact after the module set changes.

The loader ignores artifacts named for a different module hash. It also compares the compiled
service and alias ids with the graph it would build, Core's services plus the active modules'
services, so an artifact with an outdated graph falls back even when its module hash matches. A missing, malformed or unusable artifact selects the runtime
container and registers an administrator warning. The warning is a degraded-state notice: it does
not stop Core from booting.

The hash covers the manifest and every active module's key and version. It detects an artifact
built for a different module set, but it cannot detect changed implementations or arguments when
that hash stays the same.
Releases must regenerate the compiled artifact when service definitions change; such changes also
need a module version update if the artifact name is expected to distinguish them.

`Kernel::container()` returns the selected PSR-11 container after boot. Calling it before boot
throws `LogicException`. `Kernel::containerIsCompiled()` reports whether this request loaded the
matching compiled artifact.

## WordPress registrations

The container exposes the `KernelBootRegistrar` port. Its WordPress adapter registers the
container-status notice, `PendingMigrationNotice`, and `WpCliRegistrar`. Kernel depends on that
port, so WordPress functions and platform classes remain inside `Adapter\WordPress`.

Boot only adds hooks and commands. The pending-migration notice reads the migration report when an
administrator renders the page; the CLI doctor command reports state, and only the explicit
`wp joos core migrate` command applies migrations.

## Verification

`ContainerBootTest` boots the disposable WordPress site with the matching artifact, removes the
artifact, and boots a fresh request again. Both requests resolve and serve the same capability; the
fallback request reports that the container is not compiled. `ContainerServiceGraphParityTest`
compares the complete service-id set and resolved classes for the compiler and runtime containers.
