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

## Wiring activation

`Activation::activate()` is the entry point. The plugin bootstrap file must call it from its
activation hook; that single line belongs to the bootstrap change (JOOWP-85) and is not part of
this one. Until then the Integration suite registers the hook with a probe in `mu-plugins`.

## Tests

```bash
tools/test-wordpress up
make test-integration
```

The Integration suite activates Core twice on the disposable site, each time in a new PHP process,
and compares the schema and the migration log between the runs, the collation against the site's,
the absence of foreign keys, the claim index, and that no WordPress table changed.
