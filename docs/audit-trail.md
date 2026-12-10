# Reading the audit trail: `audit.list@v1`

Every dispatch writes one row to `joos_audit`: who called, which capability, how it ended, which request it
belonged to, how long it took and what was asked. Until this read existed only SQL could answer "who changed
what". `audit.list@v1` answers it as an operation of its own, so the audit screen and a runner that shows
the row a call just produced are built on the API and not on the table.

| | |
|---|---|
| Policy | `manage_options`: a row names the caller, the capability and what was asked, which is not for every user |
| Side effect | `PURE`: it reads the table and writes nothing. The call itself is audited like any other, so reading the trail adds a row to it |
| Order | newest first, by the row's own id. Ids only grow, so the id orders the trail without a second sort key |
| Paging | by cursor, 20 rows by default and 100 at most. The cursor carries the id of the last row answered, and the next page is the rows with a smaller id |
| Exposure | REST, Abilities and WP-CLI, like every other read |

## Filters

`actor`, `capability` and `request_id` each narrow the answer by exact match, and together they narrow it
further (a row has to satisfy every one named). An empty filter is refused by validation rather than ignored:
ignoring it would widen the answer without saying so.

A cursor is bound to the request it came from, filters included, so a cursor from one filtered walk cannot be
replayed against another.

## A walk while the trail grows

Reading the trail writes to it, and so does everything else on the site. The cursor is a row id and not an
offset, so rows appended during a walk get larger ids than the walk started at and are never visited, and
they cannot shift the rows still to come. A walk therefore reaches every row that existed when it began
exactly once. `tests/Integration/AuditListTest.php` proves it against the table: it records the newest id,
walks with a page of two while its own requests append rows, and compares what it visited with the ids the
table held at that moment.

## What a row answers

| Member | Meaning |
|---|---|
| `id` | the row's own number |
| `actor` | the way the caller authenticated and its id, or `unresolved` when the call ended before authentication |
| `capability` | the versioned key that was asked for |
| `result` | `ok`, or the problem code the call ended with |
| `request_id` | the request, the same value the response carried in `X-Request-ID` |
| `duration_ms` | how long the call took |
| `context` | what was asked, as the redacted JSON that was recorded, or `null` when none could be recorded |
| `created_at` | when the row was written, in UTC, as `Y-m-d H:i:s` |

The context was redacted when it was written and is answered as recorded: nothing here re-reads it. A row
the site wrote without a column, or with a context that is not JSON, is still listed; a page that failed on
one odd row would hide every other row on it.

## Out of scope

Deleting or exporting rows, and the retention policy, which exists already (`docs/retention.md`).
