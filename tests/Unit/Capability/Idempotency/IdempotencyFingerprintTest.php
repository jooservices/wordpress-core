<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Idempotency;

use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Idempotency\IdempotencyFingerprint;
use PHPUnit\Framework\TestCase;

/**
 * Whether two attempts asked for the same thing.
 *
 * The fingerprint decides whether a key that comes back is a retry or a caller reusing a
 * key it had already spent, so it has to see past how a transport happened to order the
 * input and it has to tell two capabilities apart.
 */
final class IdempotencyFingerprintTest extends TestCase
{
    private const KEY = 'role.create@v1';

    public function testTheOrderOfTheMembersIsNotPartOfTheRequest(): void
    {
        self::assertSame(
            $this->of(['role' => 'editor', 'name' => 'Editor']),
            $this->of(['name' => 'Editor', 'role' => 'editor']),
        );
    }

    public function testTheOrderOfAListIsPartOfTheRequest(): void
    {
        // A list is ordered by whoever sent it, so two orders are two requests.
        self::assertNotSame(
            $this->of(['capabilities' => ['edit_posts', 'publish_posts']]),
            $this->of(['capabilities' => ['publish_posts', 'edit_posts']]),
        );
    }

    public function testAMemberNestedDeeperIsSortedToo(): void
    {
        self::assertSame(
            $this->of(['owns' => ['a' => 1, 'b' => 2]]),
            $this->of(['owns' => ['b' => 2, 'a' => 1]]),
        );
    }

    public function testTheSameInputMeansSomethingElseToAnotherCapability(): void
    {
        self::assertNotSame(
            $this->of(['role' => 'editor']),
            IdempotencyFingerprint::of(CapabilityKey::fromString('role.delete@v1'), ['role' => 'editor']),
        );
    }

    public function testAnObjectIsReadAsTheMembersItCarries(): void
    {
        self::assertSame($this->of(['role' => 'editor']), $this->of((object) ['role' => 'editor']));
    }

    public function testAValueJsonCannotCarryStillLeavesAFingerprint(): void
    {
        // A resource reaches no capability through a transport, but a fingerprint that
        // threw here would turn a strange input into a fault instead of a refusal.
        $handle = fopen('php://memory', 'rb');

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->of(['stream' => $handle]));

        if (is_resource($handle)) {
            fclose($handle);
        }
    }

    public function testAnInputThatIsNeitherListNorMapIsStillARequest(): void
    {
        // A capability whose input is a bare value has a fingerprint like any other, and
        // two different bare values are two different requests.
        self::assertNotSame($this->of('editor'), $this->of('author'));
        self::assertSame($this->of(7), $this->of(7));
    }

    public function testADifferentValueIsADifferentRequest(): void
    {
        self::assertNotSame($this->of(['role' => 'editor']), $this->of(['role' => 'author']));
    }

    private function of(mixed $input): string
    {
        return IdempotencyFingerprint::of(CapabilityKey::fromString(self::KEY), $input);
    }
}
