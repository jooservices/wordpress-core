<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

/**
 * Reads the meta of a post, term, user or comment.
 *
 * The port answers one stored value, or null when the object has no such key, the
 * keys the object holds with what WordPress says about each, and whether WordPress
 * marks a key as protected. It does not decide who may use a protected key: that is
 * the capability's policy, and keeping the two apart is what lets a reader be
 * swapped without changing who is refused.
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
     * Every meta key the object holds, with its registered and protected flags.
     *
     * The order is the implementation's: a list capability sorts the keys before it
     * pages them, because the cursor is a key and is only meaningful against a stable
     * order. An object that does not exist is not found, as it is for a read.
     *
     * @return list<MetaKey>
     */
    public function keys(string $objectType, int $objectId): array;

    /**
     * Refuses an object that does not exist, so a write cannot create meta for an id
     * WordPress has no object for. A caller that needs both a check and a read gets
     * one fault rather than two ways to disagree about what exists.
     */
    public function requireExists(string $objectType, int $objectId): void;

    /**
     * Whether WordPress marks the key as protected for this object type. The answer
     * is WordPress's own, including any filter a site added, so a key Core itself
     * would not have called protected is still refused when the site says so.
     */
    public function isProtected(string $objectType, string $key): bool;
}
