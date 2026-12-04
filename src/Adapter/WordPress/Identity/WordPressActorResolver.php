<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Identity;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\ActorResolver;
use JOOservices\Core\Identity\Mechanism;
use WP_User;

/**
 * Resolves the three identities WordPress already supports, in the order WordPress's own REST
 * authentication tries them: an application password, then the logged-in cookie with a REST
 * nonce, then nobody.
 *
 * The request is the server array the transport hands in, so nothing here reads a superglobal.
 * Cookies are read by WordPress itself.
 */
final class WordPressActorResolver implements ActorResolver
{
    private const API_REQUEST_FILTER = 'application_password_is_api_request';

    /**
     * @param array<string, mixed> $server
     */
    public function __construct(private readonly array $server)
    {
    }

    public function resolve(): Actor
    {
        $username = $this->server['PHP_AUTH_USER'] ?? null;

        if (is_string($username) && $username !== '') {
            return $this->byApplicationPassword($username);
        }

        return $this->byCookie();
    }

    private function byApplicationPassword(string $username): Actor
    {
        $password = $this->server['PHP_AUTH_PW'] ?? null;

        // WordPress only honours application passwords on its own REST and XML-RPC requests.
        // A capability dispatched through Core is an API request whatever transport carried it.
        add_filter(self::API_REQUEST_FILTER, '__return_true');

        try {
            $user = wp_authenticate_application_password(null, $username, is_string($password) ? $password : '');
        } finally {
            remove_filter(self::API_REQUEST_FILTER, '__return_true');
        }

        if (!$user instanceof WP_User) {
            throw new ProblemException('joos.unauthenticated');
        }

        wp_set_current_user($user->ID);

        return Actor::authenticated($user->ID, Mechanism::APPLICATION_PASSWORD);
    }

    private function byCookie(): Actor
    {
        $userId = wp_validate_auth_cookie('', 'logged_in');
        $nonce = $this->server['HTTP_X_WP_NONCE'] ?? null;

        // WordPress ignores a cookie that arrives without a nonce, which is what stops another
        // site from acting as a logged-in visitor. Doing the same keeps the two in agreement.
        if ($userId === false || !is_string($nonce) || $nonce === '') {
            return Actor::anonymous();
        }

        // A nonce is made for the current user, so the user has to be set before it can be checked.
        wp_set_current_user($userId);

        if (wp_verify_nonce($nonce, 'wp_rest') === false) {
            wp_set_current_user(0);

            throw new ProblemException('joos.unauthenticated');
        }

        return Actor::authenticated($userId, Mechanism::COOKIE);
    }
}
