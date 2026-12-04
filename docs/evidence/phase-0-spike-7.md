# Phase 0 — Spike 7: claim without deadlocks using SKIP LOCKED

Owner: JOOWP-109 (measurement spike, not a feature).
Date measured: 2026-12-04.
Harness: `tools/spikes/lease-race` (the JOOWP-82 harness, extended with a `skiplocked` mode and an `--index` selector — not a second harness).

This spike extends the JOOWP-82 measurement (docs/evidence/phase-0-spikes-5-6.md). JOOWP-82 proved the planned lease-claim UPDATE correct but deadlock-heavy: 1867–2034 deadlocks per run in autocommit and 4070–14451 with an explicit transaction, because the UPDATE modifies `status` and `lease_until`, two columns of its own claim index. This spike measures the standard replacement — `SELECT … FOR UPDATE SKIP LOCKED` followed by `UPDATE … WHERE id IN (…)` — under the same harness, and measures the effect of the claim index.

## Environment (same disposable stack shape as JOOWP-82)

| Item | Value |
| --- | --- |
| Stack | `WP_TEST_PROJECT=joos-spike7` `WP_TEST_PORT=18591` via `tools/test-wordpress up` |
| MariaDB | 11.4.14 (`server_info 11.4.14-MariaDB-ubu2404`) |
| PHP (site) | 8.5.13 (`wordpress:cli-php8.5` for the claimers) |
| WordPress | 7.1.5 |
| Transaction isolation | REPEATABLE-READ |
| SKIP LOCKED | supported (confirmed with a `SELECT … FOR UPDATE SKIP LOCKED` probe) |

## Table, index, seed

Same `joos_jobs_spike` shape as JOOWP-82, 5000 seeded rows, one distinct `run_after` second per row (deterministic `ORDER BY run_after`), `status='pending'`, `lease_until=NULL`. Only the claim index differs between the two measured configurations:

- `--index=claim` → `INDEX idx_status_run_after_lease_until (status, run_after, lease_until)` (the planned claim index, which the UPDATE modifies).
- `--index=run_after_id` → `INDEX idx_run_after_id (run_after, id)` (an index the UPDATE does not modify).

## Claim statement (SKIP LOCKED, short transaction per claim)

Each claim is a short transaction — begin, lock candidates with SKIP LOCKED, update by primary key, commit — the autocommit-style shape JOOWP-82 already showed is preferable to a long explicit transaction:

```sql
START TRANSACTION;
SELECT id FROM `joos_jobs_spike`
 WHERE status = 'pending' AND run_after <= NOW()
   AND (lease_until IS NULL OR lease_until < NOW())
 ORDER BY run_after, id LIMIT ? FOR UPDATE SKIP LOCKED;
UPDATE `joos_jobs_spike`
   SET lease_owner = ?, lease_until = NOW() + INTERVAL 60 SECOND, status = 'claimed'
 WHERE id IN (...);
COMMIT;
```

Six concurrent claimers, each on its own mysqli connection, repeat that transaction until no more rows are pending. On a deadlock (1213) or lock-wait timeout (1205) the claimer rolls back and retries after a jittered backoff (0..2000 µs); the statement is unchanged. `innodb_lock_wait_timeout` = 10 seconds per session.

## Commands run

```bash
cd /home/joos/Workspaces/JOOservices/projects/wordpress-sdk
WP_TEST_ENV_FILE=/home/joos/Workspaces/.tmp/opencode/joos-spike7.env.test \
WP_TEST_PROJECT=joos-spike7 WP_TEST_PORT=18591 tools/test-wordpress up

# version + SKIP LOCKED support probe (inside the wpcli container)
docker compose --project-name joos-spike7 \
  --env-file /home/joos/Workspaces/.tmp/opencode/joos-spike7.env.test \
  -f compose.test.yaml run --rm -T wpcli php -r '… SELECT … FOR UPDATE SKIP LOCKED …'

cd tools/spikes/lease-race   # (in this worktree)
WP_TEST_ENV_FILE=/home/joos/Workspaces/.tmp/opencode/joos-spike7.env.test \
WP_TEST_PROJECT=joos-spike7 ./run.sh --rows=5000 --workers=6 --batch=10 --mode=skiplocked --index=claim
# … three times for --index=claim, then three times for --index=run_after_id
```

## Results

Three consecutive runs per index. `double_claimed` is the number of rows claimed by more than one claimer; it must be zero.

### SKIP LOCKED with the claim index `(status, run_after, lease_until)`

| Run | rows per claimer (0..5) | total claimed | double claimed | wall time | deadlocks (1213) | lock-wait timeouts (1205) |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | 600, 2750, 610, 510, 0, 530 | 5000 | 0 | 3980.06 ms | 19 | 0 |
| 2 | 0, 0, 880, 4120, 0, 0 | 5000 | 0 | 3415.53 ms | 0 | 0 |
| 3 | 840, 3010, 0, 270, 430, 450 | 5000 | 0 | 3651.16 ms | 12 | 0 |

### SKIP LOCKED with the index `(run_after, id)`

| Run | rows per claimer (0..5) | total claimed | double claimed | wall time | deadlocks (1213) | lock-wait timeouts (1205) |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | 850, 810, 850, 840, 840, 810 | 5000 | 0 | 5550.80 ms | 0 | 0 |
| 2 | 830, 860, 830, 840, 840, 800 | 5000 | 0 | 5626.70 ms | 0 | 0 |
| 3 | 840, 830, 840, 840, 830, 820 | 5000 | 0 | 5799.88 ms | 0 | 0 |

The only error observed in either configuration was `1213 Deadlock found when trying to get lock; try restarting transaction`. No lock-wait timeout (1205) occurred in any run.

## Index comparison

The claim index and the non-modified index trade the two metrics against each other:

| Metric | claim index `(status, run_after, lease_until)` | index `(run_after, id)` |
| --- | --- | --- |
| deadlocks (1213) | 19 / 0 / 12 | 0 / 0 / 0 |
| wall time | 3980.06 / 3415.53 / 3651.16 ms | 5550.80 / 5626.70 / 5799.88 ms |
| double claimed | 0 / 0 / 0 | 0 / 0 / 0 |

- **Fewer deadlocks:** `(run_after, id)` — zero in all three runs, versus 0–19 with the claim index.
- **Lower wall time:** `(status, run_after, lease_until)` — ~3.4–4.0 s versus ~5.5–5.8 s.

There is no configuration that wins both. The claim index is faster because `status` is the leading column, so the scan seeks straight to pending rows and stops touching a row once it becomes claimed. But that is exactly why it still deadlocks: the UPDATE moves each claimed row out of the `pending` range by rewriting two columns of the index, so the index writes collide across claimers even under SKIP LOCKED. The `(run_after, id)` index is never modified by the UPDATE, so it produces no deadlock, but its scan has to read past already-claimed rows (filtering on `status`) each time, which costs the extra ~2 s on 5000 rows.

## Comparison against JOOWP-82

| Claim | Mode / index | wall time (3 runs) | deadlocks (1213) |
| --- | --- | --- | --- |
| planned UPDATE (JOOWP-82) | autocommit | 1817.55 / 1986.93 / 2216.23 ms | 1867 / 2011 / 2034 |
| planned UPDATE (JOOWP-82) | explicit transaction | 4842.96 / 7577.92 / 63473.99 ms | 4070 / 5966 / 14451 |
| SKIP LOCKED (this spike) | claim index | 3980.06 / 3415.53 / 3651.16 ms | 19 / 0 / 12 |
| SKIP LOCKED (this spike) | index `(run_after, id)` | 5550.80 / 5626.70 / 5799.88 ms | 0 / 0 / 0 |

`double_claimed = 0` in every run of every configuration: neither the planned UPDATE nor the SKIP LOCKED claim ever hands the same row to two claimers.

## Conclusion — which claim statement and index the design adopts

The claim statement for the job queue (JOOWP-52) and the runner (Phase 4) is the SKIP LOCKED claim:

```sql
SELECT id FROM `{prefix}joos_jobs`
 WHERE status = 'pending' AND run_after <= NOW()
   AND (lease_until IS NULL OR lease_until < NOW())
 ORDER BY run_after, id LIMIT ? FOR UPDATE SKIP LOCKED;
UPDATE `{prefix}joos_jobs`
   SET lease_owner = ?, lease_until = NOW() + INTERVAL 60 SECOND, status = 'claimed'
 WHERE id IN (...);
```

run inside one short transaction (begin → select → update → commit), not autocommit and not a long explicit transaction.

The index the design should carry is `(run_after, id)`, not `(status, run_after, lease_until)`. The reason is the deadlock count, which is the whole point of this spike: `(run_after, id)` is the only measured configuration with zero deadlocks, while the claim index still produces 0–19 deadlocks because the UPDATE rewrites two of its own columns. The ~2 s extra wall time on a 5000-row backlog (≈7 ms vs ≈11 ms per claim at batch 10) is a one-time, negligible price against the cost of deadlock-retry machinery and its unpredictable tail latency, and a queue claim that never needs a retry is the stated goal.

The claim index `(status, run_after, lease_until)` is disproved and should not be created. A known forward-looking caveat: `(run_after, id)` does not filter `status` during the scan, so its cost grows with retained rows rather than pending rows; retention/archival of claimed rows (Confluence §13, Phase 1) bounds that cost and is not measured here.

## Cleanup proof

- Each run drops `joos_jobs_spike` at its end (`dropped table=joos_jobs_spike`). Verified after the runs: `SHOW TABLES` lists only the `wp_*` tables; no `joos_jobs_spike` remains.
- The disposable stack was torn down with the same variables used to bring it up:

```bash
cd /home/joos/Workspaces/JOOservices/projects/wordpress-sdk
WP_TEST_ENV_FILE=/home/joos/Workspaces/.tmp/opencode/joos-spike7.env.test \
WP_TEST_PROJECT=joos-spike7 WP_TEST_PORT=18591 tools/test-wordpress down
```

  `down` removed containers `joos-spike7-wordpress-1` and `joos-spike7-db-1`, volumes `joos-spike7_wordpress_data` and `joos-spike7_db_data`, and network `joos-spike7_default`, and deleted the env file. Verified after teardown: `docker ps -a`, `docker volume ls`, `docker network ls` show no `joos-spike7` entries, port 18591 is no longer listening, and the env file is gone.
