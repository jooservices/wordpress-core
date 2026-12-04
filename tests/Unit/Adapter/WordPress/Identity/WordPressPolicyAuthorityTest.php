<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Identity;

use JOOservices\Core\Adapter\WordPress\Identity\WordPressPolicyAuthority;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Identity\PolicyAuthority;
use JOOservices\Core\Tests\Unit\Fixtures\WordPressIdentity;
use PHPUnit\Framework\TestCase;

final class WordPressPolicyAuthorityTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once __DIR__ . '/../../../Fixtures/WordPressIdentity.php';
        require_once __DIR__ . '/../../../Fixtures/wordpress-identity.php';
    }

    protected function setUp(): void
    {
        WordPressIdentity::reset();
    }

    public function testThePolicyNameIsAskedOfWordPressForTheActorsUser(): void
    {
        WordPressIdentity::$capabilities = [3 => ['manage_options']];
        $authority = new WordPressPolicyAuthority();
        $actor = Actor::authenticated(3, Mechanism::COOKIE);

        self::assertInstanceOf(PolicyAuthority::class, $authority);
        self::assertTrue($authority->permits($actor, new PolicyRequirement('manage_options')));
        self::assertFalse($authority->permits($actor, new PolicyRequirement('edit_users')));
        self::assertSame(['user_can:3:manage_options', 'user_can:3:edit_users'], WordPressIdentity::$calls);
    }

    public function testTheAnonymousActorIsAskedAsUserZero(): void
    {
        $authority = new WordPressPolicyAuthority();

        self::assertFalse($authority->permits(Actor::anonymous(), new PolicyRequirement('read')));
        self::assertSame(['user_can:0:read'], WordPressIdentity::$calls);
    }
}
