<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Identity;

use InvalidArgumentException;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\TokenScope;
use PHPUnit\Framework\TestCase;

/**
 * What a token may do, and what a row that is not a scope answers.
 */
final class TokenScopeTest extends TestCase
{
    public function testAScopeAllowsWhatItNamesAndNothingElse(): void
    {
        $scope = new TokenScope(['settings.get@v1', 'settings.set@v1']);

        self::assertTrue($scope->allows(CapabilityKey::fromString('settings.get@v1')));
        self::assertFalse($scope->allows(CapabilityKey::fromString('settings.delete@v1')));
        // A later version of the same operation is another capability.
        self::assertFalse($scope->allows(CapabilityKey::fromString('settings.get@v2')));
    }

    public function testTheSameCapabilityTwiceIsOneCapability(): void
    {
        self::assertSame(['settings.get@v1'], (new TokenScope(['settings.get@v1', 'settings.get@v1']))->capabilities);
    }

    public function testAScopeIsKeptInOneOrderWhateverOrderItWasAskedIn(): void
    {
        // The row an operator reads should not depend on how the request happened to
        // order the list.
        $asked = new TokenScope(['settings.set@v1', 'cache.get@v1']);

        self::assertSame(['cache.get@v1', 'settings.set@v1'], $asked->capabilities);
    }

    public function testANameThatIsNotACapabilityKeyIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TokenScope(['settings.get']);
    }

    public function testAScopeThatNamesNothingIsRefused(): void
    {
        // A token that may do nothing is not a token: it would authenticate and then be
        // refused everywhere, which tells its holder nothing.
        $this->expectException(InvalidArgumentException::class);

        new TokenScope([]);
    }

    public function testAnAccountIsNeededForATokenToActAs(): void
    {
        // A token belongs to an account, and user 0 is nobody: a token for nobody would
        // authenticate as a caller the policy authority cannot answer about.
        $this->expectException(InvalidArgumentException::class);

        Actor::byToken(0, new TokenScope(['settings.get@v1']));
    }

    public function testARowIsReadBackAsTheScopeItHolds(): void
    {
        $scope = TokenScope::fromJson('["settings.get@v1","cache.get@v1"]');

        self::assertInstanceOf(TokenScope::class, $scope);
        self::assertSame(['cache.get@v1', 'settings.get@v1'], $scope->capabilities);
    }

    public function testARowThatIsNotAScopeIsNoScopeAtAll(): void
    {
        // An empty scope would be a token that may do nothing, so a row Core cannot read
        // is not answered as one: a storage fault must not become a silent refusal.
        foreach (['', 'not json', '"a string"', '[]', '[7]', '["settings.get"]'] as $stored) {
            self::assertNull(TokenScope::fromJson($stored), $stored);
        }
    }

    public function testAScopeSurvivesTheRowItIsStoredIn(): void
    {
        $scope = new TokenScope(['settings.get@v1']);

        self::assertEquals($scope, TokenScope::fromJson($scope->toJson()));
    }
}
