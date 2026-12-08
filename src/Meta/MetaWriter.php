<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

/**
 * Writes meta for a post, term, user or comment.
 *
 * It is a port of its own rather than a method on the reader, because a caller that
 * may only read should be given something that can only read. It knows nothing about
 * which keys are protected: that stays the capability's policy.
 */
interface MetaWriter
{
    /**
     * Stores the value and answers whether the stored value changed. A write that
     * stores what was already there changed nothing, which is not a failure. An
     * object that does not exist is not found, and the write does not create it.
     */
    public function write(string $objectType, int $objectId, string $key, mixed $value): bool;

    /**
     * Removes the whole key, or only the rows holding the given value, and answers
     * whether anything was removed. A key or value the object does not hold removes
     * nothing and is not a failure; an object that does not exist is not found.
     *
     * A value of null, an empty string or false is not a target WordPress can name:
     * its delete path reads each as no value, so a caller must omit the value to
     * delete the whole key instead.
     */
    public function delete(string $objectType, int $objectId, string $key, mixed $value, bool $hasValue): bool;
}
