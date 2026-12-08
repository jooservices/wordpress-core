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

    /**
     * The absolute moment each entry expires, zero when it never does, so the stand-in
     * can honour a ttl the way a real object cache does.
     *
     * @var array<string, int>
     */
    public static array $expiresAt = [];

    /** The current moment the stand-ins answer for, so a test can lapse an entry without sleeping. */
    public static int $now = 0;

    /** The site id the cache stand-in reports, so a test can move between sites. */
    public static int $blogId = 1;
}
