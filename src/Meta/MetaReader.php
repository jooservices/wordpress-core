<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

/**
 * Reads one meta value for a post, term, user or comment.
 *
 * The port answers the stored value, or null when the object has no such key, and
 * it answers whether WordPress marks the key as protected. It does not decide who
 * may use a protected key: that is the capability's policy, and keeping the two
 * apart is what lets a reader be swapped without changing who is refused.
 */
interface MetaReader
{
    /**
     * The stored value, or null when the key is absent. An object that does not
     * exist is not an absent key: the implementation reports it as not found, so a
     * caller cannot mistake a missing object for an empty value.
     */
    public function read(string $objectType, int $objectId, string $key): mixed;

    /**
     * Whether WordPress marks the key as protected for this object type. The answer
     * is WordPress's own, including any filter a site added, so a key Core itself
     * would not have called protected is still refused when the site says so.
     */
    public function isProtected(string $objectType, string $key): bool;
}
