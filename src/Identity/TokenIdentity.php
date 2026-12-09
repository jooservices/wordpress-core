<?php

declare(strict_types=1);

namespace JOOservices\Core\Identity;

/**
 * Turns a token a request presented into the actor it acts as.
 *
 * It is a port so that what resolves an identity from a header is told how to read a
 * token rather than knowing the table it is stored in: the adapter that reads the header
 * has no business holding a database connection.
 */
interface TokenIdentity
{
    /**
     * The actor a token acts as. A token nobody issued, one that was revoked and one
     * whose expiry has passed are all the same refusal, because telling them apart would
     * answer a question the caller has no right to ask.
     */
    public function actorFor(string $plaintext): Actor;
}
