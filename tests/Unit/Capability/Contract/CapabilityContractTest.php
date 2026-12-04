<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Contract;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use PHPUnit\Framework\TestCase;

final class CapabilityContractTest extends TestCase
{
    public function testContractStoresItsEightTypedMembers(): void
    {
        $key = CapabilityKey::fromString('settings.get@v1');
        $inputSchema = new SchemaReference('settings/get-input.json');
        $outputSchema = new SchemaReference('settings/get-output.json');
        $requiredPolicy = new PolicyRequirement('settings.read');
        $exposure = new ExposureFlags(true, new AbilityExposure(true, true), true);

        $contract = new CapabilityContract(
            $key,
            $inputSchema,
            $outputSchema,
            $requiredPolicy,
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            $exposure,
        );

        self::assertSame($key, $contract->key);
        self::assertSame($inputSchema, $contract->inputSchema);
        self::assertSame($outputSchema, $contract->outputSchema);
        self::assertSame($requiredPolicy, $contract->requiredPolicy);
        self::assertSame(SideEffectClass::PURE, $contract->sideEffectClass);
        self::assertSame(TransactionMode::NONE, $contract->transactionMode);
        self::assertSame(IdempotencyRule::IDEMPOTENT, $contract->idempotencyRule);
        self::assertSame($exposure, $contract->exposure);
    }

    public function testEnumsExposeTheirClosedSets(): void
    {
        self::assertSame(
            ['pure', 'local_write', 'external', 'mixed'],
            array_map(static fn (SideEffectClass $case): string => $case->value, SideEffectClass::cases()),
        );
        self::assertSame(
            ['none', 'optional', 'required'],
            array_map(static fn (TransactionMode $case): string => $case->value, TransactionMode::cases()),
        );
        self::assertSame(
            ['none', 'idempotent', 'key_required'],
            array_map(static fn (IdempotencyRule $case): string => $case->value, IdempotencyRule::cases()),
        );
    }
}
