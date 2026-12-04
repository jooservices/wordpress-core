<?php

declare(strict_types=1);

namespace JOOservices\Core\Identity;

/**
 * How an actor proved who it is. Scoped Core tokens are a later phase and are not a case yet.
 */
enum Mechanism: string
{
    case APPLICATION_PASSWORD = 'application_password';
    case COOKIE = 'cookie';
    case ANONYMOUS = 'anonymous';
}
