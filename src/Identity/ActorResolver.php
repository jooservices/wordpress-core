<?php

declare(strict_types=1);

namespace JOOservices\Core\Identity;

interface ActorResolver
{
    /**
     * Resolve the actor of the current request. A request that presented no credentials
     * is the anonymous actor. Credentials that were presented and are wrong are not
     * anonymous: the implementation throws a ProblemException carrying joos.unauthenticated.
     */
    public function resolve(): Actor;
}
