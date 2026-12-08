<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaCapabilities;
use JOOservices\Core\Meta\MetaKeyPolicy;
use PHPUnit\Framework\TestCase;

/**
 * A protected key is refused unless the actor holds the policy the contract declares.
 */
final class MetaKeyPolicyTest extends TestCase
{
    public function testAProtectedKeyIsRefusedUnlessTheActorHoldsThePolicyTheContractDeclares(): void
    {
        $reader = new RecordingMetaReader(protected: true, value: 'secret');
        $actors = new RecordingActorResolver();
        $authority = new RecordingPolicyAuthority(false);
        $policy = new MetaKeyPolicy($reader, $actors, $authority);

        try {
            $policy->assertAllowed('post', '_joos_hidden');
            self::fail('A protected key was allowed for an actor who lacks the policy.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.meta.protected', $refusal->problemCode());
            self::assertSame(403, $refusal->status());
            self::assertSame('Protected meta key', $refusal->title());
        }

        // The refusal is the check itself: nothing was read, and the policy asked for
        // is the one the contract declares, not a second name.
        self::assertSame(0, $reader->reads);
        self::assertSame(1, $reader->checks);
        self::assertSame(1, $actors->resolves);
        self::assertSame([MetaCapabilities::PROTECTED_KEY_POLICY], $authority->policies);
        self::assertSame('manage_options', MetaCapabilities::PROTECTED_KEY_POLICY);
    }

    public function testAProtectedKeyIsAllowedWhenTheActorHoldsThatPolicy(): void
    {
        $reader = new RecordingMetaReader(protected: true);
        $actors = new RecordingActorResolver();
        $authority = new RecordingPolicyAuthority(true);
        $policy = new MetaKeyPolicy($reader, $actors, $authority);

        $policy->assertAllowed('user', '_joos_hidden');

        self::assertSame(0, $reader->reads);
        self::assertSame([MetaCapabilities::PROTECTED_KEY_POLICY], $authority->policies);
        self::assertSame(1, $actors->resolves);
    }

    public function testAnOrdinaryKeyDoesNotAskWhoTheActorIs(): void
    {
        $reader = new RecordingMetaReader(protected: false);
        $actors = new RecordingActorResolver();
        $authority = new RecordingPolicyAuthority(false);
        $policy = new MetaKeyPolicy($reader, $actors, $authority);

        $policy->assertAllowed('comment', 'joos_note');

        self::assertSame(0, $actors->resolves);
        self::assertSame([], $authority->policies);
        self::assertSame(1, $reader->checks);
    }
}
