<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Identity;

use JOOservices\Core\Adapter\WordPress\Identity\WordPressActorResolver;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\RequestEnvironment;
use JOOservices\Core\Identity\TokenIdentity;
use JOOservices\Core\Identity\TokenScope;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\ActorResolver;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Tests\Unit\Fixtures\WordPressIdentity;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class WordPressActorResolverTest extends TestCase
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

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUnderWpCliTheActorIsTheUserWpCliWasToldToRunAs(): void
    {
        WordPressIdentity::$currentUser = 7;
        // A command line carries no application password and no cookie, so without this
        // the operator would be refused however they identified themselves to WP-CLI.
        $resolver = $this->resolver(['PHP_AUTH_USER' => 'ada', 'PHP_AUTH_PW' => 'abcd efgh'], wpCli: true);

        $actor = $resolver->resolve();

        self::assertSame(7, $actor->id);
        self::assertSame(Mechanism::WP_CLI, $actor->mechanism);
        self::assertNotContains('wp_validate_auth_cookie:logged_in', WordPressIdentity::$calls);
        self::assertNotContains('wp_authenticate_application_password:ada:abcd efgh', WordPressIdentity::$calls);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testACommandRunWithoutAUserIsRefusedRatherThanRunAsNobody(): void
    {
        WordPressIdentity::$currentUser = 0;
        $resolver = $this->resolver([], wpCli: true);

        $this->expectException(ProblemException::class);

        try {
            $resolver->resolve();
        } catch (ProblemException $refusal) {
            self::assertSame('joos.unauthenticated', $refusal->problemCode());
            throw $refusal;
        }
    }

    public function testAC2ABearerTokenResolvesToItsAccountWithItsScopeAndIsTriedFirst(): void
    {
        // A caller that presented a token has said which credential it is using, so an
        // application password in the same request is not looked at: falling through
        // would act as somebody with wider rights than the token was issued for.
        WordPressIdentity::$applicationPasswordUser = 99;

        $actor = $this->resolver(
            ['HTTP_AUTHORIZATION' => 'Bearer the-token', 'PHP_AUTH_USER' => 'ada', 'PHP_AUTH_PW' => 'abcd'],
            tokens: self::tokenFor('the-token'),
        )->resolve();

        self::assertSame(12, $actor->id);
        self::assertSame(Mechanism::TOKEN, $actor->mechanism);
        self::assertSame(['settings.get@v1'], $actor->scope?->capabilities);
        self::assertContains('wp_set_current_user:12', WordPressIdentity::$calls);
    }

    public function testAHeaderApacheRewroteIsReadToo(): void
    {
        // Apache leaves the header here when it rewrites the request, which is how a
        // token reaches PHP on a good many sites.
        $actor = $this->resolver(
            ['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer the-token'],
            tokens: self::tokenFor('the-token'),
        )->resolve();

        self::assertSame(Mechanism::TOKEN, $actor->mechanism);
    }

    public function testAC3ATokenTheSiteDoesNotKnowIsUnauthenticated(): void
    {
        $this->expectException(ProblemException::class);

        $this->resolver(['HTTP_AUTHORIZATION' => 'Bearer a-guess'])->resolve();
    }

    public function testAnAuthorizationHeaderOfAnotherSchemeIsNotAToken(): void
    {
        // Basic authentication is WordPress's own application password, which PHP has
        // already split into the two variables the next branch reads.
        $actor = $this->resolver(['HTTP_AUTHORIZATION' => 'Basic YWRhOnNlY3JldA=='])->resolve();

        self::assertTrue($actor->isAnonymous());
    }

    public function testAValidApplicationPasswordResolvesToItsUser(): void
    {
        WordPressIdentity::$applicationPasswordUser = 12;
        $resolver = $this->resolver(['PHP_AUTH_USER' => 'ada', 'PHP_AUTH_PW' => 'abcd efgh']);

        $actor = $resolver->resolve();

        self::assertInstanceOf(ActorResolver::class, $resolver);
        self::assertSame(12, $actor->id);
        self::assertSame(Mechanism::APPLICATION_PASSWORD, $actor->mechanism);
        self::assertContains('wp_set_current_user:12', WordPressIdentity::$calls);
        self::assertNotContains('wp_validate_auth_cookie:logged_in', WordPressIdentity::$calls);
    }

    public function testTheApplicationPasswordCheckRunsAsAnApiRequestAndTheFilterIsRemoved(): void
    {
        WordPressIdentity::$applicationPasswordUser = 12;

        $this->resolver(['PHP_AUTH_USER' => 'ada', 'PHP_AUTH_PW' => 'x'])->resolve();

        self::assertTrue(WordPressIdentity::$filterActiveDuringAuthentication);
        self::assertFalse(WordPressIdentity::$filterActive);
        self::assertContains('add_filter:application_password_is_api_request', WordPressIdentity::$calls);
        self::assertContains('remove_filter:application_password_is_api_request', WordPressIdentity::$calls);
    }

    public function testAWrongApplicationPasswordIsUnauthenticatedNotAnonymous(): void
    {
        $this->expectException(ProblemException::class);
        $this->expectExceptionMessage('The request needs valid credentials.');

        $this->resolver(['PHP_AUTH_USER' => 'ada', 'PHP_AUTH_PW' => 'wrong'])->resolve();
    }

    public function testAUsernameWithoutAPasswordIsTreatedAsAWrongPassword(): void
    {
        try {
            $this->resolver(['PHP_AUTH_USER' => 'ada'])->resolve();
            self::fail('A username with no password was accepted.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.unauthenticated', $failure->problemCode());
            self::assertContains('wp_authenticate_application_password:ada:', WordPressIdentity::$calls);
        }
    }

    public function testALoggedInCookieWithAValidNonceResolvesToItsUser(): void
    {
        WordPressIdentity::$cookieUser = 4;
        WordPressIdentity::$nonceResult = 1;

        $actor = $this->resolver(['HTTP_X_WP_NONCE' => 'n0nce'])->resolve();

        self::assertSame(4, $actor->id);
        self::assertSame(Mechanism::COOKIE, $actor->mechanism);
        self::assertSame(
            ['wp_validate_auth_cookie:logged_in', 'wp_set_current_user:4', 'wp_verify_nonce:n0nce:wp_rest'],
            WordPressIdentity::$calls,
        );
    }

    public function testACookieWithoutANonceIsAnonymousAsWordPressTreatsIt(): void
    {
        WordPressIdentity::$cookieUser = 4;

        foreach ([[], ['HTTP_X_WP_NONCE' => ''], ['HTTP_X_WP_NONCE' => ['array']]] as $server) {
            $actor = $this->resolver($server)->resolve();

            self::assertTrue($actor->isAnonymous());
        }

        self::assertNotContains('wp_verify_nonce:n0nce:wp_rest', WordPressIdentity::$calls);
        self::assertNotContains('wp_set_current_user:4', WordPressIdentity::$calls);
    }

    public function testACookieWithAnInvalidNonceIsUnauthenticatedAndLeavesNoCurrentUser(): void
    {
        WordPressIdentity::$cookieUser = 4;

        try {
            $this->resolver(['HTTP_X_WP_NONCE' => 'stale'])->resolve();
            self::fail('A stale nonce was accepted.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.unauthenticated', $failure->problemCode());
            $calls = WordPressIdentity::$calls;
            self::assertSame('wp_set_current_user:0', end($calls));
        }
    }

    public function testNoCredentialsAtAllIsTheAnonymousActor(): void
    {
        foreach ([[], ['PHP_AUTH_USER' => '', 'PHP_AUTH_PW' => 'x'], ['PHP_AUTH_USER' => ['ada']]] as $server) {
            $actor = $this->resolver($server)->resolve();

            self::assertTrue($actor->isAnonymous());
            self::assertSame(0, $actor->id);
        }
    }

    /**
     * @param array<string, mixed> $server
     */
    /**
     * An identity that answers for one token, acting as account 12 with one capability.
     */
    private static function tokenFor(string $plaintext): StubbedTokenIdentity
    {
        return new StubbedTokenIdentity(
            $plaintext,
            Actor::byToken(12, new TokenScope(['settings.get@v1'])),
        );
    }

    /**
     * @param array<string, mixed> $server
     */
    private function resolver(
        array $server,
        bool $wpCli = false,
        ?TokenIdentity $tokens = null,
    ): WordPressActorResolver {
        if ($wpCli) {
            // WP-CLI defines this constant before WordPress loads; a constant cannot be
            // undefined, which is why the tests that set it run in their own process.
            define('WP_CLI', true);
        }

        return new WordPressActorResolver(
            new RequestEnvironment($server),
            $tokens ?? new StubbedTokenIdentity(),
        );
    }
}
