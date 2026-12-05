<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Registry;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Registry\DuplicateCapabilityException;
use JOOservices\Core\Capability\Registry\UnknownCapabilityException;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\Fixtures\StaticCapabilityHandler;
use PHPUnit\Framework\TestCase;

final class CapabilityRegistryTest extends TestCase
{
    public function testKeepsAndResolvesCoexistingIndependentVersions(): void
    {
        $registry = new CapabilityRegistry();
        $versionOne = $this->contract('settings.get@v1', 'settings/get-v1-output.json');
        $versionTwo = $this->contract('settings.get@v2', 'settings/get-v2-output.json');

        $this->register($registry, $versionOne);
        $this->register($registry, $versionTwo);

        self::assertSame($versionOne, $registry->resolve($versionOne->key));
        self::assertSame($versionTwo, $registry->resolve($versionTwo->key));
        self::assertNotSame($versionOne, $versionTwo);
        self::assertNotSame($versionOne->outputSchema, $versionTwo->outputSchema);
        self::assertSame('settings.get@v1', $versionOne->key->toString());
        self::assertSame('settings.get@v2', $versionTwo->key->toString());
    }

    public function testUnknownThirdVersionHasAStableErrorCode(): void
    {
        $registry = new CapabilityRegistry();
        $this->register($registry, $this->contract('settings.get@v1', 'settings/get-v1-output.json'));
        $this->register($registry, $this->contract('settings.get@v2', 'settings/get-v2-output.json'));

        try {
            $registry->resolve(CapabilityKey::fromString('settings.get@v3'));
        } catch (UnknownCapabilityException $exception) {
            self::assertSame('joos.capability.unknown', $exception->errorCode());

            return;
        }

        self::fail('An unregistered capability version should have been refused.');
    }

    public function testDuplicateKeyAndVersionHasAStableErrorCode(): void
    {
        $registry = new CapabilityRegistry();
        $this->register($registry, $this->contract('settings.get@v1', 'settings/get-v1-output.json'));

        try {
            $this->register($registry, $this->contract('settings.get@v1', 'settings/get-v1-output.json'));
        } catch (DuplicateCapabilityException $exception) {
            self::assertSame('joos.capability.duplicate', $exception->errorCode());

            return;
        }

        self::fail('A duplicate capability key and version should have been refused.');
    }

    private function contract(string $key, string $outputSchema): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference(StaticCapabilityHandler::class),
            new SchemaReference('settings/get-input.json'),
            new SchemaReference($outputSchema),
            new PolicyRequirement('settings.read'),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(false, new AbilityExposure(false, false), false),
        );
    }

    private function register(CapabilityRegistry $registry, CapabilityContract $contract): void
    {
        $registry->register(
            $contract,
            new RuntimeContainer([
                new ServiceDefinition(StaticCapabilityHandler::class, StaticCapabilityHandler::class, [[]]),
            ]),
        );
    }

    public function testEveryRegisteredContractCanBeWalkedAndTheListCannotBeChanged(): void
    {
        // This is what lets a transport generate itself from the registry instead of each
        // capability carrying route code. Without it the REST adapter cannot exist.
        $registry = new CapabilityRegistry();

        self::assertSame([], $registry->contracts());

        $first = $this->contract('settings.get@v1', 'settings/get-v1-output.json');
        $second = $this->contract('settings.set@v1', 'settings/set-v1-output.json');
        $this->register($registry, $first);
        $this->register($registry, $second);

        self::assertSame([$first, $second], $registry->contracts());

        $taken = $registry->contracts();
        $taken[] = $this->contract('nothing.added@v1', 'settings/get-v1-output.json');

        self::assertSame([$first, $second], $registry->contracts());
    }
}
