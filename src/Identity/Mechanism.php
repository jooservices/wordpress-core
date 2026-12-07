<?php

declare(strict_types=1);

namespace JOOservices\Core\Identity;

/**
 * How an actor proved who it is. Scoped Core tokens are a later phase and are not a case yet.
 *
 * WP_CLI is the operator at a shell on the server: WP-CLI decides who that is, through its
 * own --user option, and Core records which user it was told rather than how the shell was
 * reached.
 */
enum Mechanism: string
{
    case APPLICATION_PASSWORD = 'application_password';
    case WP_CLI = 'wp_cli';
    case COOKIE = 'cookie';
    case ANONYMOUS = 'anonymous';
}
