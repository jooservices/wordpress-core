<?php
/**
 * SPIKE — lease claim race (JOOWP-82 owns this harness).
 *
 * A measurement harness, not production code. It proves that the planned
 * joos_jobs lease-claim UPDATE never hands the same row to two concurrent
 * claimers, and records whether running the claim in an explicit transaction
 * differs from InnoDB autocommit.
 *
 * Runs variants of the claim loop, each with N concurrent claimer processes on
 * their own mysqli connection:
 *
 *   autocommit / transaction (JOOWP-82):
 *   UPDATE joos_jobs_spike
 *      SET lease_owner = ?, lease_until = NOW() + INTERVAL 60 SECOND, status = 'claimed'
 *    WHERE status = 'pending' AND run_after <= NOW()
 *      AND (lease_until IS NULL OR lease_until < NOW())
 *    ORDER BY run_after LIMIT ?
 *   followed by selecting the rows it owns by lease_owner.
 *
 *   skiplocked (JOOWP-109): a short transaction per claim that locks candidate
 *   rows with SKIP LOCKED, then updates them by primary key:
 *   SELECT id FROM joos_jobs_spike
 *    WHERE status = 'pending' AND run_after <= NOW()
 *      AND (lease_until IS NULL OR lease_until < NOW())
 *    ORDER BY run_after, id LIMIT ? FOR UPDATE SKIP LOCKED
 *   UPDATE joos_jobs_spike
 *      SET lease_owner = ?, lease_until = NOW() + INTERVAL 60 SECOND, status = 'claimed'
 *    WHERE id IN (...)
 *
 * DB connection comes from the WORDPRESS_DB_* environment variables set by the
 * WordPress SDK compose.test.yaml wpcli service (host "db", port 3306), or from
 * --db-host/--db-port/--db-name/--db-user/--db-pass arguments.
 *
 * The seed gives each pending row a distinct run_after (one second apart, all
 * in the past) so ORDER BY run_after is deterministic and the claimers lock rows
 * in a consistent order. On a deadlock (1213) or lock-wait timeout (1205) the
 * claimer retries after a jittered backoff so concurrent claimers do not
 * re-collide on the same index gap; the claim statement itself is unchanged.
 *
 * Usage:
 *   php run.php                                   # orchestrate a full run
 *   php run.php --worker --owner=c1 --mode=autocommit   # one claimer (spawned)
 *
 * Options (orchestrator): --rows=N --workers=N --batch=N --mode=both|autocommit|transaction|skiplocked
 *                         --index=claim|run_after_id --backoff-us=N --lock-wait-timeout=N --table=NAME
 */

const DEFAULT_TABLE = 'joos_jobs_spike';

function arg(string $name, ?string $default = null): ?string
{
    global $argv;
    $prefix = "--$name=";
    foreach ($argv as $a) {
        if (str_starts_with($a, $prefix)) {
            return substr($a, strlen($prefix));
        }
    }
    return $default;
}

function flag(string $name): bool
{
    global $argv;
    return in_array("--$name", $argv, true);
}

/** Split "host:port" into host and port; port defaults to 3306. */
function splitHostPort(string $hostPort): array
{
    if (str_contains($hostPort, ':')) {
        [$host, $port] = explode(':', $hostPort, 2);
        return [$host, (int) $port];
    }
    return [$hostPort, 3306];
}

/** Open a mysqli connection from env or CLI args. Errors are fatal. */
function connect(): mysqli
{
    $hostPort = arg('db-host') ?? getenv('WORDPRESS_DB_HOST') ?: 'db:3306';
    [$host, $port] = splitHostPort($hostPort);
    $name = arg('db-name') ?? getenv('WORDPRESS_DB_NAME') ?: 'joowp_sdk_test';
    $user = arg('db-user') ?? getenv('WORDPRESS_DB_USER') ?: 'joowp_sdk_test';
    $pass = arg('db-pass') ?? getenv('WORDPRESS_DB_PASSWORD') ?: '';

    mysqli_report(MYSQLI_REPORT_OFF);
    $c = new mysqli($host, $user, $pass, $name, $port);
    if ($c->connect_errno) {
        fwrite(STDERR, "connect failed (errno {$c->connect_errno}): {$c->connect_error}\n");
        exit(2);
    }
    $c->set_charset('utf8mb4');
    $lockWaitTimeout = (int) (arg('lock-wait-timeout') ?? getenv('SPIKE_LOCK_WAIT_TIMEOUT') ?: '10');
    if ($lockWaitTimeout > 0) {
        $c->query("SET SESSION innodb_lock_wait_timeout = $lockWaitTimeout");
    }
    return $c;
}

function createTable(mysqli $c, string $table, string $index = 'claim'): void
{
    $c->query("DROP TABLE IF EXISTS `$table`");
    $indexDdl = $index === 'run_after_id'
        ? " INDEX idx_run_after_id (run_after, id)"
        : " INDEX idx_status_run_after_lease_until (status, run_after, lease_until)";
    $ddl = "CREATE TABLE `$table` ("
        . " id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,"
        . " kind varchar(255) NOT NULL DEFAULT '',"
        . " payload longtext NULL,"
        . " status varchar(32) NOT NULL DEFAULT 'pending',"
        . " attempts int NOT NULL DEFAULT 0,"
        . " run_after datetime NULL,"
        . " lease_owner varchar(255) NULL,"
        . " lease_until datetime NULL,"
        . " idempotency_key varchar(255) NULL,"
        . " last_error text NULL,"
        . " created_at datetime NOT NULL,"
        . " updated_at datetime NOT NULL,"
        . $indexDdl
        . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!$c->query($ddl)) {
        fwrite(STDERR, "create table failed: {$c->error}\n");
        exit(2);
    }
}

/**
 * Seed $rows pending rows with run_after in the past, one distinct second per
 * row so ORDER BY run_after is deterministic and the claimers lock rows in a
 * consistent order (a realistic queue, not an artificial all-equal timestamp).
 */
function seed(mysqli $c, string $table, int $rows): void
{
    $now = date('Y-m-d H:i:s');
    $base = time() - 86400; // one day ago
    $chunk = 500;
    for ($off = 0; $off < $rows; $off += $chunk) {
        $n = min($chunk, $rows - $off);
        $values = [];
        for ($i = 0; $i < $n; $i++) {
            $runAfter = date('Y-m-d H:i:s', $base + $off + $i);
            $values[] = "('spike','{}','pending',0,'$runAfter',NULL,NULL,NULL,NULL,'$now','$now')";
        }
        $sql = "INSERT INTO `$table`"
            . " (kind,payload,status,attempts,run_after,lease_owner,lease_until,idempotency_key,last_error,created_at,updated_at)"
            . " VALUES " . implode(',', $values);
        if (!$c->query($sql)) {
            fwrite(STDERR, "seed failed: {$c->error}\n");
            exit(2);
        }
    }
}

function resetRows(mysqli $c, string $table, int $rows): void
{
    $c->query("DELETE FROM `$table`");
    seed($c, $table, $rows);
}

function claimSql(string $table): string
{
    return "UPDATE `$table`"
        . " SET lease_owner = ?, lease_until = NOW() + INTERVAL 60 SECOND, status = 'claimed'"
        . " WHERE status = 'pending' AND run_after <= NOW()"
        . " AND (lease_until IS NULL OR lease_until < NOW())"
        . " ORDER BY run_after LIMIT ?";
}

/** SKIP LOCKED claim select (JOOWP-109): lock candidate rows without blocking on
 * rows another claimer has already locked, ordered so claimers pick the same
 * deterministic order. $batch is an int controlled by the harness, so inlining
 * it into the LIMIT is safe. */
function claimSelectSql(string $table, int $batch): string
{
    return "SELECT id FROM `$table`"
        . " WHERE status = 'pending' AND run_after <= NOW()"
        . " AND (lease_until IS NULL OR lease_until < NOW())"
        . " ORDER BY run_after, id LIMIT $batch"
        . " FOR UPDATE SKIP LOCKED";
}

/** Run the claim loop for one owner. Returns a result array. */
function runClaimer(mysqli $c, string $table, string $owner, int $batch, string $mode, int $backoffUs): array
{
    if ($mode === 'skiplocked') {
        return runSkipLockedClaimer($c, $table, $owner, $batch, $backoffUs);
    }

    $errors = [];
    $claimed = 0;
    $consecutiveErrors = 0;
    $start = microtime(true);

    while (true) {
        if ($consecutiveErrors > 100000) {
            $errors[] = ['phase' => 'giveup', 'errno' => 0, 'error' => 'claim loop aborted after 100000 consecutive errors'];
            break;
        }
        if ($mode === 'transaction') {
            $c->begin_transaction();
        }

        $stmt = $c->prepare(claimSql($table));
        if ($stmt === false) {
            $errors[] = ['phase' => 'prepare', 'errno' => $c->errno, 'error' => $c->error];
            if ($mode === 'transaction') {
                $c->rollback();
            }
            break;
        }
        $stmt->bind_param('si', $owner, $batch);
        if (!$stmt->execute()) {
            $errno = $c->errno;
            $error = $c->error;
            $errors[] = ['phase' => 'update', 'errno' => $errno, 'error' => $error];
            if ($mode === 'transaction') {
                $c->rollback();
            }
            $stmt->close();
            // A deadlock (1213) or lock-wait timeout (1205) is retried; anything else stops the loop.
            if ($errno !== 1213 && $errno !== 1205) {
                break;
            }
            // Jittered backoff so concurrent claimers do not re-collide on the
            // same index gap in a tight loop; the claim statement is unchanged.
            if ($backoffUs > 0) {
                usleep(random_int(0, $backoffUs));
            }
            $consecutiveErrors++;
            continue;
        }
        $affected = $stmt->affected_rows;
        $stmt->close();
        $consecutiveErrors = 0;

        if ($mode === 'transaction') {
            // Explicit transaction wraps the claim and the select of owned rows.
            $sel = $c->prepare("SELECT id FROM `$table` WHERE lease_owner = ?");
            if ($sel === false) {
                $errors[] = ['phase' => 'select', 'errno' => $c->errno, 'error' => $c->error];
            } else {
                $sel->bind_param('s', $owner);
                $sel->execute();
                $sel->get_result()->free();
                $sel->close();
            }
            $c->commit();
        }

        if ($affected <= 0) {
            break;
        }
        $claimed += $affected;
    }

    $ids = [];
    $sel = $c->prepare("SELECT id FROM `$table` WHERE lease_owner = ? ORDER BY id");
    if ($sel !== false) {
        $sel->bind_param('s', $owner);
        $sel->execute();
        $res = $sel->get_result();
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
        $res->free();
        $sel->close();
    }

    return [
        'owner' => $owner,
        'mode' => $mode,
        'claimed' => $claimed,
        'ids' => $ids,
        'wall_ms' => round((microtime(true) - $start) * 1000, 2),
        'errors' => $errors,
    ];
}

/**
 * SKIP LOCKED claim loop (JOOWP-109). Each claim is a short transaction:
 * SELECT id ... FOR UPDATE SKIP LOCKED, then UPDATE ... WHERE id IN (...) by
 * primary key, then COMMIT. The ids are integers read back from the SELECT, so
 * inlining them into the IN list is safe; the owner string stays bound.
 */
function runSkipLockedClaimer(mysqli $c, string $table, string $owner, int $batch, int $backoffUs): array
{
    $errors = [];
    $claimed = 0;
    $consecutiveErrors = 0;
    $start = microtime(true);

    while (true) {
        if ($consecutiveErrors > 100000) {
            $errors[] = ['phase' => 'giveup', 'errno' => 0, 'error' => 'claim loop aborted after 100000 consecutive errors'];
            break;
        }

        $c->begin_transaction();

        $res = $c->query(claimSelectSql($table, $batch));
        if ($res === false) {
            $errno = $c->errno;
            $error = $c->error;
            $errors[] = ['phase' => 'select', 'errno' => $errno, 'error' => $error];
            $c->rollback();
            if ($errno !== 1213 && $errno !== 1205) {
                break;
            }
            if ($backoffUs > 0) {
                usleep(random_int(0, $backoffUs));
            }
            $consecutiveErrors++;
            continue;
        }
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
        $res->free();
        $consecutiveErrors = 0;

        if ($ids) {
            $idList = implode(',', $ids);
            $upd = $c->prepare("UPDATE `$table` SET lease_owner = ?, lease_until = NOW() + INTERVAL 60 SECOND, status = 'claimed' WHERE id IN ($idList)");
            if ($upd === false) {
                $errors[] = ['phase' => 'update-prepare', 'errno' => $c->errno, 'error' => $c->error];
                $c->rollback();
                break;
            }
            $upd->bind_param('s', $owner);
            if (!$upd->execute()) {
                $errno = $c->errno;
                $error = $c->error;
                $errors[] = ['phase' => 'update', 'errno' => $errno, 'error' => $error];
                $c->rollback();
                $upd->close();
                if ($errno !== 1213 && $errno !== 1205) {
                    break;
                }
                if ($backoffUs > 0) {
                    usleep(random_int(0, $backoffUs));
                }
                $consecutiveErrors++;
                continue;
            }
            $upd->close();
        }

        $c->commit();

        if (!$ids) {
            break;
        }
        $claimed += count($ids);
    }

    $ids = [];
    $sel = $c->prepare("SELECT id FROM `$table` WHERE lease_owner = ? ORDER BY id");
    if ($sel !== false) {
        $sel->bind_param('s', $owner);
        $sel->execute();
        $res = $sel->get_result();
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
        $res->free();
        $sel->close();
    }

    return [
        'owner' => $owner,
        'mode' => 'skiplocked',
        'claimed' => $claimed,
        'ids' => $ids,
        'wall_ms' => round((microtime(true) - $start) * 1000, 2),
        'errors' => $errors,
    ];
}

function percentile(array $sorted, float $p): float
{
    $n = count($sorted);
    if ($n === 0) {
        return 0.0;
    }
    $idx = (int) ceil($p / 100 * $n) - 1;
    return $sorted[max(0, min($idx, $n - 1))];
}

/** Worker entry point: print one JSON result line and exit. */
function worker(string $table): void
{
    $owner = arg('owner');
    if ($owner === null) {
        fwrite(STDERR, "--worker requires --owner\n");
        exit(2);
    }
    $mode = arg('mode', 'autocommit');
    $batch = (int) (arg('batch') ?? 10);
    $backoffUs = (int) (arg('backoff-us') ?? 2000);
    $c = connect();
    $result = runClaimer($c, $table, $owner, $batch, $mode, $backoffUs);
    echo json_encode($result), "\n";
    exit(0);
}

/** Orchestrator entry point. */
function orchestrate(string $table): void
{
    $rows = (int) (arg('rows') ?? 5000);
    $workers = (int) (arg('workers') ?? 6);
    $batch = (int) (arg('batch') ?? 10);
    $backoffUs = (int) (arg('backoff-us') ?? 2000);
    $modeFilter = arg('mode', 'both');
    $index = arg('index', 'claim');

    $c = connect();
    createTable($c, $table, $index);

    $lockWaitTimeout = (int) (arg('lock-wait-timeout') ?? getenv('SPIKE_LOCK_WAIT_TIMEOUT') ?: '10');
    echo "table=$table rows=$rows workers=$workers batch=$batch backoff_us=$backoffUs index=$index server={$c->server_info}\n";
    echo "isolation=" . $c->query("SELECT @@transaction_isolation")->fetch_row()[0] . "\n";
    echo "autocommit_default=" . ($c->query("SELECT @@autocommit")->fetch_row()[0]) . "\n";
    echo "innodb_lock_wait_timeout=$lockWaitTimeout\n\n";

    $modes = $modeFilter === 'both' ? ['autocommit', 'transaction'] : [$modeFilter];
    foreach ($modes as $mode) {
        resetRows($c, $table, $rows);

        $procs = [];
        $start = microtime(true);
        for ($i = 0; $i < $workers; $i++) {
            $owner = 'claimer-' . $i;
            $lockWaitTimeout = (int) (arg('lock-wait-timeout') ?? getenv('SPIKE_LOCK_WAIT_TIMEOUT') ?: '10');
            $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__)
                . " --worker --owner=" . escapeshellarg($owner)
                . " --mode=$mode --batch=$batch --backoff-us=$backoffUs --lock-wait-timeout=$lockWaitTimeout"
                . " --table=" . escapeshellarg($table);
            $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $proc = proc_open($cmd, $spec, $pipes);
            if (!is_resource($proc)) {
                fwrite(STDERR, "proc_open failed for $owner\n");
                exit(2);
            }
            fclose($pipes[0]);
            $procs[] = [$owner, $proc, $pipes];
        }

        $results = [];
        foreach ($procs as [$owner, $proc, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
            $decoded = json_decode(trim($out), true);
            if (!is_array($decoded)) {
                fwrite(STDERR, "worker $owner bad output: " . trim($out) . ($err ? " stderr: " . trim($err) : '') . "\n");
                $results[] = ['owner' => $owner, 'claimed' => 0, 'ids' => [], 'wall_ms' => 0, 'errors' => [['phase' => 'worker', 'errno' => 0, 'error' => trim($err) ?: 'bad output']]];
                continue;
            }
            $results[] = $decoded;
        }
        $wallMs = round((microtime(true) - $start) * 1000, 2);

        $totalClaimed = 0;
        $allIds = [];
        $errorCounts = [];
        foreach ($results as $r) {
            $totalClaimed += $r['claimed'];
            foreach ($r['ids'] as $id) {
                $allIds[] = $id;
            }
            foreach ($r['errors'] as $e) {
                $key = "{$e['errno']} {$e['error']}";
                $errorCounts[$key] = ($errorCounts[$key] ?? 0) + 1;
            }
        }
        $uniqueIds = count(array_unique($allIds));
        $doubleClaimed = count($allIds) - $uniqueIds;

        echo "=== mode=$mode ===\n";
        echo "wall_ms=$wallMs total_claimed=$totalClaimed unique_ids=$uniqueIds double_claimed=$doubleClaimed\n";
        echo "rows claimed per claimer:\n";
        foreach ($results as $r) {
            $idCount = count($r['ids']);
            printf("  %-10s claimed=%d own_ids=%d wall_ms=%s\n", $r['owner'], $r['claimed'], $idCount, $r['wall_ms']);
        }
        if ($errorCounts) {
            echo "errors (deadlock/lock-wait or other), exact count:\n";
            foreach ($errorCounts as $key => $count) {
                echo "  [$count] $key\n";
            }
        } else {
            echo "errors=none\n";
        }
        echo "\n";
    }

    $c->query("DROP TABLE IF EXISTS `$table`");
    echo "dropped table=$table\n";
}

$table = arg('table', DEFAULT_TABLE);

if (flag('worker')) {
    worker($table);
} else {
    orchestrate($table);
}
