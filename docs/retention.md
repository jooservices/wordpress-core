# Retention for the Core tables

Jobs, audit and idempotency rows grow without bound unless something removes them. Retention is
that something: a service in Core that deletes the rows past each table's window, a batch at a
time, and audits what it removed. Long-term archival to external storage is out of scope.

## The windows

The defaults are one constant, `Retention\RetentionPolicy::DEFAULT_DAYS`.

| Table | Default | The window is measured from | What is removed |
| --- | --- | --- | --- |
| `joos_jobs` | 30 days | `updated_at`, the job's last change | only `completed` or `failed` jobs holding no live lease |
| `joos_idempotency` | 7 days | `expires_at`, the moment the record stopped answering retries | only records no job in flight refers to |
| `joos_audit` | 180 days | `created_at` | every row past the window |

`joos_tokens`, `joos_module_state` and `joos_schema_versions` are not retained: they grow with an
operator's own acts (issuing a token, installing a module, applying a migration), not with traffic.

A site overrides a window with the option `joos_core_retention_days`, an array of days by logical
table name:

```
wp option update joos_core_retention_days '{"joos_audit": 365}' --format=json
```

A table that is not named keeps its default. A value that is not a whole number of at least one
day is ignored and the default applies, so a typo cannot make the next run delete every row.

## Bounded batches

One statement deletes at most `RetentionPolicy::BATCH_SIZE` (500) rows, oldest first, and a run
issues at most `RetentionPolicy::MAX_BATCHES` (20) statements per table. A backlog larger than
that is finished by the next run, so no run holds a table for long however far behind it is.

## What is never removed

A job is **in flight** unless its status is `completed` or `failed` and no lease is held
(`lease_until` is empty or already past). Every other status is in flight: `pending`, `claimed`,
a status the job runner introduces later, or a finished job that still carries a lease. Retention
removes by naming what it may remove, so a status it does not know can only make it keep a row.
The job runner must record a finished job as `completed` or `failed` (the constants
`JobRepository::STATUS_COMPLETED` and `STATUS_FAILED`) for its rows to become removable.

An idempotency record is kept, however long it has been expired, while any job in flight carries
its `idempotency_key`: the job may yet be retried, and a retry that found no record would do the
work twice. The rule is in the statement itself (`NOT EXISTS` over `joos_jobs`), next to the
columns it reads, so the two tables cannot disagree about it.

## The scheduled run and the command

`Adapter\WordPress\Retention\RetentionSchedule` hooks `joos_core_retention_run` and schedules it
`daily` with `wp_schedule_event` when no event exists. `wp joos core retention:run` runs the
same service once and prints the rows removed per table:

```
Success: joos_jobs: removed 12.
Success: joos_idempotency: removed 40.
Success: joos_audit: removed 500.
```

## The audit of the run

Each run writes one `joos_audit` row: actor `system:retention`, capability `core.retention.run`,
result `ok`, and the counts as its context, for example
`{"removed":{"joos_jobs":12,"joos_idempotency":40,"joos_audit":500}}`. If a statement fails part
way, the rows already removed are still audited, with result `error`, and the failure is raised
again. The audit row is written after the deletions, so a run never removes its own record.
