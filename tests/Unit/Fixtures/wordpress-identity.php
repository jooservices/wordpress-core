<?php

declare(strict_types=1);

/**
 * Stand-ins for the WordPress identity functions the adapter calls, so it can be tested
 * without WordPress. The real behaviour is proved in the Integration suite.
 */

use JOOservices\Core\Tests\Unit\Fixtures\WordPressIdentity;

if (!class_exists('WP_User')) {
    class WP_User
    {
        public int $ID = 0;

        public function __construct(int $id = 0)
        {
            $this->ID = $id;
        }

        public function add_role(string $role): void
        {
        }

        public function remove_role(string $role): void
        {
        }

        /**
         * The role slugs the user holds, as WordPress stores them.
         *
         * @var list<string>
         */
        public array $roles = [];

        /**
         * Every capability the user holds in effect, which is what WordPress hands the
         * user_has_cap filter.
         *
         * @var array<string, bool>
         */
        public array $allcaps = [];

        /**
         * The capabilities the user holds in their own right. This fixture is the
         * declaration PHPStan resolves for WP_User, so the members the capabilities
         * adapter touches are declared here even though the tests that drive that
         * adapter use the role fixture, which stores them.
         *
         * @var array<string, bool>
         */
        public array $caps = [];

        public function add_cap(string $cap, bool $grant = true): void
        {
            $this->caps[$cap] = $grant;
        }

        public function remove_cap(string $cap): void
        {
            unset($this->caps[$cap]);
        }
    }
}

require_once __DIR__ . '/WpError.php';

if (!function_exists('wp_validate_auth_cookie')) {
    function wp_validate_auth_cookie(string $cookie = '', string $scheme = ''): int|false
    {
        WordPressIdentity::$calls[] = 'wp_validate_auth_cookie:' . $scheme;

        return WordPressIdentity::$cookieUser;
    }

    function wp_set_current_user(int $id): void
    {
        WordPressIdentity::$calls[] = 'wp_set_current_user:' . $id;
    }

    function wp_verify_nonce(string $nonce, string $action): int|false
    {
        WordPressIdentity::$calls[] = 'wp_verify_nonce:' . $nonce . ':' . $action;

        return WordPressIdentity::$nonceResult;
    }

    function add_filter(string $hook, callable|string $callback): bool
    {
        WordPressIdentity::$calls[] = 'add_filter:' . $hook;
        WordPressIdentity::$filterActive = true;

        return true;
    }

    function remove_filter(string $hook, callable|string $callback): bool
    {
        WordPressIdentity::$calls[] = 'remove_filter:' . $hook;
        WordPressIdentity::$filterActive = false;

        return true;
    }

    function wp_authenticate_application_password(mixed $input, string $username, string $password): WP_User|WP_Error
    {
        WordPressIdentity::$calls[] = 'wp_authenticate_application_password:' . $username . ':' . $password;
        WordPressIdentity::$filterActiveDuringAuthentication = WordPressIdentity::$filterActive;

        return WordPressIdentity::$applicationPasswordUser === null
            ? new WP_Error()
            : new WP_User(WordPressIdentity::$applicationPasswordUser);
    }

    function get_current_user_id(): int
    {
        WordPressIdentity::$calls[] = 'get_current_user_id';

        return WordPressIdentity::$currentUser;
    }

    function user_can(int $user, string $capability): bool
    {
        WordPressIdentity::$calls[] = 'user_can:' . $user . ':' . $capability;

        return in_array($capability, WordPressIdentity::$capabilities[$user] ?? [], true);
    }
}
