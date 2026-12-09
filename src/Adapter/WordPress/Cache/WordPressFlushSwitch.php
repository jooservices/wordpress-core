<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cache;

use JOOservices\Core\Cache\FlushSwitch;

/**
 * The deployment's answer, read from the site every time it is asked.
 *
 * A site allows flushing by defining JOOS_CACHE_FLUSH as true in wp-config.php, where
 * the rest of its deployment choices live. It is read when the question is asked rather
 * than when the container is built, so turning it on does not need the compiled
 * container rebuilt.
 *
 * Only an exact true enables it. A truthy string left in wp-config.php is the kind of
 * accident that must not empty a busy site's cache.
 *
 * The name is spelled here rather than read from the Core constant: a class constant
 * fetched from another class compiles differently depending on whether that class is
 * already loaded, which splits this method into two shapes across isolated test
 * processes and leaves branches that no test can reach. A test holds the two spellings
 * equal instead.
 */
final readonly class WordPressFlushSwitch implements FlushSwitch
{
    private const SWITCH = 'JOOS_CACHE_FLUSH';

    public function enabled(): bool
    {
        if (!defined(self::SWITCH)) {
            return false;
        }

        return constant(self::SWITCH) === true;
    }
}
