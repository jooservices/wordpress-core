<?php

declare(strict_types=1);

/**
 * Writes the admin auth cookies for the disposable site. The site is plain HTTP, so the
 * scheme is "auth", not "secure_auth".
 */

$port = getenv('JOOS_SITE_PORT');

if (!is_string($port) || $port === '') {
    fwrite(STDERR, "cookies: JOOS_SITE_PORT is required\n");
    exit(1);
}

$_SERVER['HTTP_HOST'] = '127.0.0.1:' . $port;
$_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = $port;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';

require '/var/www/html/wp-load.php';

$user = get_user_by('login', 'joos_core_admin');

if (!$user instanceof WP_User) {
    fwrite(STDERR, "cookies: admin user joos_core_admin is missing\n");
    exit(1);
}

$expiration = time() + 3600;
$auth = wp_generate_auth_cookie($user->ID, $expiration, 'auth');
$loggedIn = wp_generate_auth_cookie($user->ID, $expiration, 'logged_in');
$header = 'wordpress_' . COOKIEHASH . '=' . $auth . '; wordpress_logged_in_' . COOKIEHASH . '=' . $loggedIn;

if (file_put_contents('/tmp/joos-prefixed-cookie', $header) === false) {
    fwrite(STDERR, "cookies: could not write the cookie file\n");
    exit(1);
}

echo "cookie_written\n";
