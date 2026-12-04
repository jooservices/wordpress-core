<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Fixtures;

/**
 * Collects the statements the stand-in dbDelta receives.
 */
final class DbDeltaRecorder
{
    /** @var list<string> */
    public static array $calls = [];
}
