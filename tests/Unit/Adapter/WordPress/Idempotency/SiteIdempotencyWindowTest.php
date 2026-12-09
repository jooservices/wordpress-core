<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Idempotency;

use JOOservices\Core\Adapter\WordPress\Idempotency\SiteIdempotencyWindow;
use JOOservices\Core\Adapter\WordPress\Retention\SiteRetention;
use JOOservices\Core\Persistence\Migration\CoreTables;
use JOOservices\Core\Retention\RetentionPolicy;
use PHPUnit\Framework\TestCase;

/**
 * The window a record answers retries for is the retention the site declares for the
 * table it lives in, read from the site rather than fixed in the stage.
 */
final class SiteIdempotencyWindowTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/options.php';
        $GLOBALS['joos_options'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['joos_options']);
    }

    public function testTheDefaultWindowIsTheRetentionOfTheIdempotencyTable(): void
    {
        self::assertSame(
            RetentionPolicy::DEFAULT_DAYS[CoreTables::IDEMPOTENCY] * 86400,
            (new SiteIdempotencyWindow())->seconds(),
        );
    }

    public function testASiteThatKeepsRecordsLongerAnswersRetriesLonger(): void
    {
        // What keeps the row and what answers the retry is one window, so overriding the
        // retention of the table moves both.
        $GLOBALS['joos_options'] = [SiteRetention::OPTION => [CoreTables::IDEMPOTENCY => 2]];

        self::assertSame(2 * 86400, (new SiteIdempotencyWindow())->seconds());
    }
}
