<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Fixtures;

/**
 * What the object cache stand-ins hold, so a test can seed and inspect it.
 */
final class CacheProbe
{
    /** @var array<string, mixed> */
    public static array $store = [];

    /** @var array<string, int> */
    public static array $expiry = [];

    /** The site id the cache stand-in reports, so a test can move between sites. */
    public static int $blogId = 1;
}
