<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\RateLimit;

use JOOservices\Core\Capability\RateLimit\RateLimit;
use JOOservices\Core\Capability\RateLimit\RateLimitCounter;
use JOOservices\Core\Capability\RateLimit\RateLimitDecision;
use JOOservices\Core\Transients\TransientReader;
use JOOservices\Core\Transients\TransientWriter;

/**
 * Counts calls in a transient, which is the store every worker of a site shares.
 *
 * A transient is the WordPress-native answer to a short-lived shared counter: with no
 * persistent object cache it is a row in the options table, with one it is in that cache,
 * and either way the next request in another process reads what this one wrote. It also
 * expires by itself, which is what the end of a window is.
 *
 * The window is fixed rather than sliding: the first call of a window starts it, and the
 * window ends when the transient does.
 *
 * The count is read and written without a lock, so calls that read the same count before
 * any of them has written it are all judged against that count: requests running in
 * parallel can exceed the limit by up to the number of them running at once, anywhere in
 * the window and not only at its edge. An exact bound needs an atomic counter, which a
 * site with no persistent object cache does not have. This is the trade for one read and
 * one write, and a caller whose calls are recorded before the next one starts is refused
 * for the rest of the window.
 */
final readonly class TransientRateLimitCounter implements RateLimitCounter
{
    /** The prefix of every counter, so the keys are recognisable on a site. */
    public const PREFIX = 'joos_rate_';

    public function __construct(
        private TransientReader $reader,
        private TransientWriter $writer,
    ) {
    }

    public function hit(string $bucket, RateLimit $limit): RateLimitDecision
    {
        $key = self::PREFIX . hash('sha256', $bucket);
        $now = time();
        $window = self::window($this->reader->read($key), $now, $limit);
        $calls = $window['calls'] + 1;
        $remaining = max(1, $window['ends'] - $now);

        $reserved = $this->writer->write($key, ['calls' => $calls, 'ends' => $window['ends']], $remaining);

        // A call whose count the site did not keep is counted nowhere, so admitting it
        // would lift the limit entirely for as long as writes are refused — which is
        // when a site can least afford a loop. It is refused instead.
        if (!$reserved) {
            return new RateLimitDecision(false, $remaining);
        }

        return new RateLimitDecision($calls <= $limit->calls, $remaining);
    }

    /**
     * The window this call belongs to: the one the store holds, or a new one when there
     * is none, when what it holds is not a window, or when the one it holds has ended.
     *
     * @return array{calls: int, ends: int}
     */
    private static function window(mixed $stored, int $now, RateLimit $limit): array
    {
        $calls = is_array($stored) ? ($stored['calls'] ?? null) : null;
        $ends = is_array($stored) ? ($stored['ends'] ?? null) : null;

        if (!is_int($calls) || !is_int($ends) || $calls < 0 || $ends <= $now) {
            return ['calls' => 0, 'ends' => $now + $limit->windowSeconds];
        }

        return ['calls' => $calls, 'ends' => $ends];
    }
}
