<?php

declare(strict_types=1);

use JOOservices\Core\Tests\Unit\Fixtures\DbDeltaRecorder;

/**
 * Stand-in for WordPress's upgrade.php: records what dbDelta received.
 */
if (!function_exists('dbDelta')) {
    /**
     * @return array<string, string>
     */
    function dbDelta(string $queries = ''): array
    {
        DbDeltaRecorder::$calls[] = $queries;

        return [];
    }
}
