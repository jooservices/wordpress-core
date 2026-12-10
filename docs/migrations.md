# Core tables and the migration runner

Core stores jobs, audit, tokens, idempotency keys, schema versions and module state in six tables
of its own. They are created with `dbDelta`, the mechanism WordPress sanctions, so activation is
safe and repeatable.

## The tables

`{prefix}joos_jobs`, `{prefix}joos_audit`, `{prefix}joos_tokens`, `{prefix}joos_idempotency`,
`{prefix}joos_schema_versions`, `{prefix}joos_module_state`.

- The prefix and the charset and collation come from the site's database object, and are read on
  every call, never cached, so a multisite switch between two calls is honoured.
- No foreign key is declared, as WordPress declares none. Every table is InnoDB.
- `joos_jobs` carries the columns the lease claim needs (`id`, `kind`, `payload`, `status`,
  `attempts`, `run_after`, `lease_owner`, `lease_until`, `idempotency_key`, `last_error`,
  `created_at`, `updated_at`) and the claim index `claim (status, run_after, lease_until)`.
  The claim itself, `SELECT ... ORDER BY run_after, id FOR UPDATE SKIP LOCKED` followed by
  `UPDATE ... WHERE id IN (...)`, is not part of this change.
- Core never writes a WordPress-owned table with SQL.

## The runner

`Persistence\Migration\MigrationRunner` applies the pending migrations of one owner in id order
and records each in `joos_schema_versions` (unique on owner and migration). `pending()` only
reports; `run()` is called by an explicit act, never implicitly during a request. A module
declares its own migrations under its own owner key; Core's owner key is `core`.

The runner depends on the `Persistence\Database` port. The only implementation,
`Adapter\WordPress\Persistence\WpdbDatabase`, lives in the WordPress adapter, as does
`Adapter\WordPress\Activation`, which applies the Core migrations and reports pending ones.

## Owners

Each owner has its own rows in `joos_schema_versions`. Applying a migration for `core` does not
advance another owner's version, and the reverse is also true. `MigrationRegistry` holds the
owners and the migrations each one declares. `CoreMigrations::register()` registers Core under
the owner key `core`. A module registers on the same registry under its own owner key.

`PendingMigrationReporter` asks `MigrationRunner::pending()` for every registered owner. It only
reads. The admin notice and the doctor command both read that report.

## Reporting a pending migration

A pending migration is shown to an administrator and by the doctor command. It does not run
because a request arrived.

- The admin notice is a warning (`notice-warning`) visible to a user who can `manage_options`.
  The text names each owner that has outstanding migrations and tells the operator to run
  `wp joos core migrate`. When nothing is outstanding the notice is not shown.
  `Adapter\WordPress\Admin\PendingMigrationNotice::registerOnSite()` hooks it. The plugin
  bootstrap does not call that yet; the call belongs with the bootstrap wiring, as activation
  does. The Integration suite stands in for it with a must-use plugin.
- `wp joos core doctor` prints the same state and changes nothing. An owner with nothing
  outstanding is `up to date`. An owner with outstanding migrations is `pending`, spoken as a
  warning. The command exits 0 either way: a pending migration is reported, not treated as a
  crashed command.
- `Adapter\WordPress\Cli\WpCliRegistrar::register()` adds the commands only when WP-CLI is
  present, so a normal request never loads them. WP-CLI is not a package dependency; the
  adapter calls it only when the class can be called. The bootstrap does not call `register()`
  yet, for the same reason it does not yet hook activation.

Booting the kernel does not apply migrations. `Kernel::boot()` has no path to `MigrationRunner::run()`.

## The migrate command

`wp joos core migrate` applies the pending migrations of every registered owner, in id order,
and reports each owner it advanced (`Applied core: 2026120401_create_core_tables.`). A second
run finds nothing pending, reports `No migrations were pending.`, and leaves the schema version
where it is. There is no automatic rollback.

## Wiring activation

`Activation::activate()` is the entry point. The plugin bootstrap file must call it from its
activation hook; that single line belongs to the bootstrap change (JOOWP-85) and is not part of
this one. Until then the Integration suite registers the hook with a probe in `mu-plugins`.

## Reading the schema state without a shell

`wp joos core doctor` prints it, and `status.get@v1` answers it over REST, over Abilities and over
WP-CLI. Both read one reader, so neither can report a schema state the other contradicts; see
[`status.md`](status.md).

## Tests

```bash
tools/test-wordpress up
make test-integration
```

The Integration suite activates Core twice on the disposable site, each time in a new PHP process,
and compares the schema and the migration log between the runs, the collation against the site's,
the absence of foreign keys, the claim index, and that no WordPress table changed.
