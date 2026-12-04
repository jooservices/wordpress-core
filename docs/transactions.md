# The unit of work

Core's data argument is that a transaction can wrap a WordPress write because Core writes through
the same connection WordPress does. `Persistence\Transaction\UnitOfWork` is that transaction, and
`tests/Integration/UnitOfWorkTest.php` proves it on a real disposable WordPress with a real
`wp_insert_post` and a real row in `{prefix}joos_jobs`.

```php
$unit->run(TransactionMode::REQUIRED, function () use ($database): int {
    // a Core write, through the Database port
    // a WordPress write, through WordPress's own functions (inside src/Adapter/WordPress/)
});
```

`run()` returns what the block returns, commits when it returns, and rolls back and rethrows the
block's own exception when it throws.

## One vocabulary: `TransactionMode`

The mode is the one a capability contract already declares.

| Mode | What `run()` does |
| --- | --- |
| `NONE` | Runs the block. No transaction, no database call. |
| `REQUIRED` | Runs the block in a transaction, or refuses with `TransactionException`. |
| `OPTIONAL` | Runs it in a transaction when every table can take part in one; otherwise runs it without one. |

`OPTIONAL` is the only mode that degrades, because the contract promises nothing for it.
`REQUIRED` never does.

## Nesting: savepoints

MySQL has no nested transaction: a second `START TRANSACTION` commits the first. The unit of work
therefore keeps a depth. The outermost block runs `START TRANSACTION` and `COMMIT`; an inner block
runs `SAVEPOINT` and `RELEASE SAVEPOINT`, and `ROLLBACK TO SAVEPOINT` when it fails.

Savepoints were chosen over a reference-counted outer transaction because a counter can only
roll back everything: it cannot undo an inner block and let the outer one continue. With
savepoints:

- an inner block never commits, so it cannot commit the outer one early;
- an inner failure undoes exactly the inner work; if the outer block catches it and carries on,
  the outer work is committed without the inner work;
- if the failure propagates, every level rolls back and the whole transaction is rolled back.

`NONE` inside a transaction just runs. `REQUIRED` inside a `NONE` block opens the real transaction.
The depth lives in the `UnitOfWork` instance, so keep one instance per connection.

## Refusing an engine without transactions

A table on MyISAM ignores `ROLLBACK`: the guarantee would be false while looking true. Before the
outermost `REQUIRED` block, the unit of work asks the `Database` port for the tables of the current
site that are not on InnoDB (`tablesWithoutTransactions()`); if there are any it throws
`TransactionException` naming them and the block never runs.

- **Cost.** One `information_schema.TABLES` read per outermost transaction, none for inner blocks
  or for `NONE`. The integration test prints the measured time and the number of tables.
- **Scope.** The check covers every table that begins with the current site's prefix, not only the
  tables a block writes, because the unit of work cannot know what the block will touch. One
  stray MyISAM table with that prefix therefore refuses every `REQUIRED` block. That is the honest
  answer: a rollback could not be trusted. Tables of another prefix, and on multisite the
  network-wide tables when a sub-site is current, are not examined.
- The refusal is a `TransactionException`, not a catalogue error: `src/Error/` belongs to another
  change, so mapping it to a `joos.*` code is left for a follow-up.

## What a transaction cannot cover

- DDL (`CREATE`, `ALTER`, `DROP`, and so `dbDelta`) commits implicitly in MySQL. Do not run
  migrations inside a block.
- If something inside the block issues its own `COMMIT`, the transaction ends there.
- If the server rolls the transaction back itself (a deadlock), the savepoint is gone, the rollback
  fails, and `TransactionException` reports that, with the work's own failure attached as its
  previous exception.
- Writes to another database, another site's connection, or an external system (distributed
  transactions are out of scope).
- Side effects WordPress performs outside the database, such as a hook that calls a remote service
  or an object-cache write, are not undone. Rows are; the cache may briefly hold a post that no
  longer exists until the request ends.

## The port

`Database` gained `begin()`, `commit()`, `rollBack()`, `savepoint()`, `releaseSavepoint()`,
`rollBackToSavepoint()` and `tablesWithoutTransactions()`. `WpdbDatabase` sends them through the
`$wpdb` the site already holds. A savepoint name must be letters, digits and underscores.
