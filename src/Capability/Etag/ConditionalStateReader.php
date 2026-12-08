<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Etag;

/**
 * Reads the represented state a write is about to change, so the If-Match it carries can
 * be compared against the state the caller last saw.
 *
 * It is a port because where the current state lives is the site's business: the area
 * whose writes require If-Match supplies the reader that answers the state those writes
 * would overwrite, in the same shape its read capability returns, so the ETag a read
 * reported and the ETag the write compares are the same value.
 */
interface ConditionalStateReader
{
    public function currentState(mixed $input): mixed;
}
