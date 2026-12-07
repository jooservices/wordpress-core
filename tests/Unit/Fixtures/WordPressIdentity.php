<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Fixtures;

/**
 * What the stand-in WordPress identity functions answer, and what they were asked.
 */
final class WordPressIdentity
{
    /** @var int|false what wp_validate_auth_cookie returns */
    public static int|false $cookieUser = false;

    /** @var int|false what wp_verify_nonce returns */
    public static int|false $nonceResult = false;

    /** @var int|null the user id wp_authenticate_application_password accepts, null for none */
    public static ?int $applicationPasswordUser = null;

    /** @var array<int, list<string>> capabilities by user id */
    public static array $capabilities = [];

    /** @var int what get_current_user_id returns */
    public static int $currentUser = 0;

    /** @var list<string> */
    public static array $calls = [];

    public static bool $filterActiveDuringAuthentication = false;

    public static bool $filterActive = false;

    public static function reset(): void
    {
        self::$cookieUser = false;
        self::$nonceResult = false;
        self::$applicationPasswordUser = null;
        self::$capabilities = [];
        self::$currentUser = 0;
        self::$calls = [];
        self::$filterActiveDuringAuthentication = false;
        self::$filterActive = false;
    }
}
