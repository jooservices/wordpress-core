<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

use JOOservices\Core\Error\ProblemException;

/**
 * The arguments WordPress will see, decided in one place.
 *
 * WordPress names an event by the md5 of serialize() of its argument list, and
 * serialize keeps order and PHP types: [1] and ["1"] are different events, and so
 * are ["a", "b"] and ["b", "a"]. Retyping or reordering would make a later call
 * miss the event this one stored and leave it running. A nested object keeps the
 * key order it arrived with, because that order is part of the same hash.
 */
final class EventArguments
{
    /**
     * The list to hand to WordPress, unchanged.
     *
     * Anything that is not a list is a fault: the schema only produces a list, and an
     * associative array would hash differently from the list of its values.
     *
     * @return list<mixed>
     */
    public static function forWordPress(mixed $args): array
    {
        if (!is_array($args) || !array_is_list($args)) {
            throw new ProblemException('joos.internal');
        }

        return $args;
    }

    /**
     * The cron key WordPress stores for this list.
     *
     * It is the md5 of serialize(), so an event just written is named the same way a
     * later list walk names it. The list must be the one forWordPress() returned.
     *
     * @param list<mixed> $args
     */
    public static function signature(array $args): string
    {
        return md5(serialize($args));
    }
}
