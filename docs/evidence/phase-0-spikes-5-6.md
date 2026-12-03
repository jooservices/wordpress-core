# Phase 0 — Spikes 5 and 6: evidence

Owner: JOOWP-82 (measurement spike, not a feature).
Date measured: 2026-12-04.
Harnesses: `tools/spikes/lease-race` (Spike 5) and `tools/spikes/boot-cost` (Spike 6).

Environment (both spikes used the same disposable stack, read-only use of the WordPress SDK harness):

| Item | Value |
| --- | --- |
| Stack | `WP_TEST_PROJECT=joos-spike56` `WP_TEST_PORT=18590` via `tools/test-wordpress up` |
| MariaDB | 11.4.14 (server_info `11.4.14-MariaDB-ubu2404`) |
| PHP (site) | 8.5.13 (`wordpress:php8.5-apache`) |
| WordPress | 7.1.5 |
| Transaction isolation | REPEATABLE-READ |
| Object cache | off (`wp_using_ext_object_cache()` = `false`, no drop-in) |

---

## Spike 5 - lease claim race

Objective (Confluence "Core - Architecture and Infrastructure" §14 item 5): prove lease claiming does not double-run under load, and record whether autocommit differs from an explicit transaction.

### Table, index, seed

Temporary table `joos_jobs_spike` matching the planned `joos_jobs` shape:

```sql
CREATE TABLE `joos_jobs_spike` (
  id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind varchar(255) NOT NULL DEFAULT '',
  payload longtext NULL,
  status varchar(32) NOT NULL DEFAULT 'pending',
  attempts int NOT NULL DEFAULT 0,
  run_after datetime NULL,
  lease_owner varchar(255) NULL,
  lease_until datetime NULL,
  idempotency_key varchar(255) NULL,
  last_error text NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  INDEX idx_status_run_after_lease_until (status, run_after, lease_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
```

Seed: 5000 rows, `status='pending'`, `run_after` in the past with one distinct second per row (so `ORDER BY run_after` is deterministic), `lease_until=NULL`.

### Claim statement (exactly as planned, unchanged)

```sql
UPDATE `joos_jobs_spike`
   SET lease_owner = ?, lease_until = NOW() + INTERVAL 60 SECOND, status = 'claimed'
 WHERE status = 'pending' AND run_after <= NOW()
   AND (lease_until IS NULL OR lease_until < NOW())
 ORDER BY run_after LIMIT ?
```

Each of 6 concurrent claimers runs on its own mysqli connection, repeatedly executing that UPDATE followed by `SELECT id FROM joos_jobs_spike WHERE lease_owner = ?`, until no more rows are pending. On a deadlock (1213) or lock-wait timeout (1205) the claimer retries after a jittered backoff (0..2000 µs); the statement itself is unchanged. `innodb_lock_wait_timeout` was set to 10 seconds per session.

### Commands run

```bash
cd /home/joos/Workspaces/JOOservices/projects/wordpress-sdk
WP_TEST_ENV_FILE=/home/joos/Workspaces/.tmp/opencode/joos-spike56.env.test \
WP_TEST_PROJECT=joos-spike56 WP_TEST_PORT=18590 tools/test-wordpress up

cd tools/spikes/lease-race   # (in this worktree)
WP_TEST_ENV_FILE=/home/joos/Workspaces/.tmp/opencode/joos-spike56.env.test \
WP_TEST_PROJECT=joos-spike56 ./run.sh --rows=5000 --workers=6 --batch=10
```

The harness `run.sh` mounts `run.php` into the SDK `wpcli` container (`wordpress:cli-php8.5`, PHP 8.5.13) which reaches the MariaDB service directly on the internal network.

### Results

Three consecutive runs. `double_claimed` is the number of rows claimed by more than one claimer; it must be zero.

| Run | Mode | rows per claimer (0..5) | total claimed | double claimed | wall time | deadlocks (1213) | lock-wait timeouts (1205) |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | autocommit | 860, 720, 800, 970, 690, 960 | 5000 | 0 | 2216.23 ms | 2034 | 0 |
| 1 | transaction | 790, 870, 1030, 780, 710, 820 | 5000 | 0 | 4842.96 ms | 4070 | 0 |
| 2 | autocommit | 850, 820, 810, 920, 800, 800 | 5000 | 0 | 1986.93 ms | 2011 | 0 |
| 2 | transaction | 980, 760, 810, 830, 850, 770 | 5000 | 0 | 7577.92 ms | 5966 | 0 |
| 3 | autocommit | 860, 820, 770, 830, 780, 940 | 5000 | 0 | 1817.55 ms | 1867 | 0 |
| 3 | transaction | 850, 780, 760, 860, 870, 880 | 5000 | 0 | 63473.99 ms | 14451 | 0 |

The only error observed was:

```
1213 Deadlock found when trying to get lock; try restarting transaction
```

No lock-wait timeout (1205) occurred in any run.

### Autocommit versus explicit transaction

The result **differs**. The explicit transaction variant (begin → claim → select owned rows → commit) was consistently worse than autocommit:

| Metric | autocommit (3 runs) | transaction (3 runs) |
| --- | --- | --- |
| wall time | 1817.55 / 1986.93 / 2216.23 ms | 4842.96 / 7577.92 / 63473.99 ms |
| deadlocks (1213) | 1867 / 2011 / 2034 | 4070 / 5966 / 14451 |

Transaction mode produced more deadlocks (4070–14451 vs 1867–2034) and higher, more variable wall time (up to 63.5 s in run 3). Holding the transaction open across the claim and the follow-up select lengthens lock hold time and increases collisions; it buys nothing for correctness here.

### Deadlock note (relevant to the design)

Under 6 concurrent claimers the claim statement deadlocks heavily. `SHOW ENGINE INNODB STATUS` during a run showed a transaction `ACTIVE 43 sec` holding 2290 lock structs and 2339 row locks, blocked waiting on an insert-intention lock at the index supremum. The UPDATE moves each claimed row's `status` and `lease_until` — both columns of the claim index `(status, run_after, lease_until)` — so the scan takes next-key/gap locks that collide across claimers. With no backoff the tight retry loop livelocked: the run did not complete within 15 minutes. With a 0..2000 µs jittered backoff it completes in ~2 s (autocommit) to ~5–64 s (transaction). This is a real property of the planned statement, not an artifact of the harness.

### Conclusion — Spike 5

The lease-claim UPDATE never hands the same row to two concurrent claimers: `double_claimed = 0` in all six mode/runs, so lease claiming does not double-run (AC1 holds). However, the claim as specified deadlocks heavily under concurrency because it modifies two columns of its own claim index, and it requires a deadlock-retry with backoff to terminate. An explicit transaction around claim-and-select is worse than autocommit and should not be used for claiming.

---

## Spike 6 - per-request boot cost

Objective (Confluence §14 item 6): measure the per-request boot cost of an empty Core on a site without an object cache, as milliseconds.

### Tool and command

Tool: `curl 8.5.0`. For each request the total transfer time is recorded:

```bash
curl -s -o /dev/null -w '%{time_total}' http://127.0.0.1:18590/
```

50 requests per case (the minimum required), preceded by 5 warm-up requests that are not counted. Median and 95th percentile are the nearest-rank percentile (`ceil(p/100 · n)`). The full loop is `tools/spikes/boot-cost/run.sh`, run as:

```bash
cd tools/spikes/boot-cost   # (in this worktree)
WP_TEST_ENV_FILE=/home/joos/Workspaces/.tmp/opencode/joos-spike56.env.test \
WP_TEST_PROJECT=joos-spike56 ./run.sh
```

### Cases

1. **Baseline** — stock WordPress with no joos plugin active.
2. **Minimal plugin** — `joos-spike-boot` active. The plugin is `joos-spike-boot.php` which only does:

```php
require __DIR__ . '/autoload.php';
\JoosSpikeBoot\Kernel::boot();
```

where `autoload.php` is an `spl_autoload_register` loader and `Kernel::boot()` is an empty static method.

### Results

| Run | Case | n | median (ms) | p95 (ms) |
| --- | --- | --- | --- | --- |
| 1 | baseline (no plugin) | 50 | 78.007 | 115.556 |
| 1 | minimal plugin | 50 | 76.505 | 95.893 |
| 2 | baseline (no plugin) | 50 | 83.446 | 112.302 |
| 2 | minimal plugin | 50 | 76.993 | 94.320 |
| 3 | baseline (no plugin) | 50 | 77.048 | 113.735 |
| 3 | minimal plugin | 50 | 74.404 | 94.773 |

The minimal plugin's median was 74.4–77.0 ms against a baseline median of 77.0–83.4 ms. The difference is within the run-to-run noise floor (baseline medians themselves vary by ~6 ms between runs); the measured per-request cost of the minimal plugin (autoloader plus one static method) is effectively zero, not distinguishable from 0 ms.

### Conclusion — Spike 6

On a site with no object cache (PHP 8.5.13, WordPress 7.1.5), requiring an autoloader and calling one empty static method per request adds no measurable per-request boot cost (median difference ≤ ~2 ms and within noise, at times negative). This settles the question that an empty Core's baseline boot is not itself a cost; any real boot cost would come from later phases (compiled container load, module booting), which this spike does not measure.

---

## Cleanup proof

- The lease-race harness drops `joos_jobs_spike` at the end of every run (`dropped table=joos_jobs_spike`). Verified after the runs: `SHOW TABLES` lists only the `wp_*` tables; no `joos_jobs_spike` remains.
- The boot-cost harness deactivates and deletes `joos-spike-boot`. Verified after the runs: `wp-content/plugins/` contains only `akismet`, `hello.php`, `index.php`.
- The disposable stack was torn down with the same variables used to bring it up:

```bash
cd /home/joos/Workspaces/JOOservices/projects/wordpress-sdk
WP_TEST_ENV_FILE=/home/joos/Workspaces/.tmp/opencode/joos-spike56.env.test \
WP_TEST_PROJECT=joos-spike56 WP_TEST_PORT=18590 tools/test-wordpress down
```

  `down` removed containers `joos-spike56-wordpress-1` and `joos-spike56-db-1`, volumes `joos-spike56_wordpress_data` and `joos-spike56_db_data`, and network `joos-spike56_default`, and deleted the env file. Verified after teardown: `docker ps -a`, `docker volume ls`, `docker network ls` show no `joos-spike56` entries, port 18590 is no longer listening, and the env file is gone.
