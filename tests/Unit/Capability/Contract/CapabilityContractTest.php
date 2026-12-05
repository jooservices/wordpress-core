<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Contract;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\FieldPolicy;
use JOOservices\Core\Capability\Contract\FieldRule;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use PHPUnit\Framework\TestCase;

final class CapabilityContractTest extends TestCase
{
    public function testContractStoresItsTypedMembersIncludingTheHandlerReference(): void
    {
        $key = CapabilityKey::fromString('settings.get@v1');
        $handler = new CapabilityHandlerReference('settings.get');
        $inputSchema = new SchemaReference('settings/get-input.json');
        $outputSchema = new SchemaReference('settings/get-output.json');
        $requiredPolicy = new PolicyRequirement('settings.read');
        $exposure = new ExposureFlags(true, new AbilityExposure(true, true), true);

        $contract = new CapabilityContract(
            $key,
            $handler,
            $inputSchema,
            $outputSchema,
            $requiredPolicy,
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            $exposure,
        );

        self::assertSame($key, $contract->key);
        self::assertSame($handler, $contract->handler);
        self::assertSame($inputSchema, $contract->inputSchema);
        self::assertSame($outputSchema, $contract->outputSchema);
        self::assertSame($requiredPolicy, $contract->requiredPolicy);
        self::assertSame(SideEffectClass::PURE, $contract->sideEffectClass);
        self::assertSame(TransactionMode::NONE, $contract->transactionMode);
        self::assertSame(IdempotencyRule::IDEMPOTENT, $contract->idempotencyRule);
        self::assertSame($exposure, $contract->exposure);
    }

    public function testTheFieldPolicyIsTheNinthMemberAndDefaultsToRestrictingNothing(): void
    {
        $contract = $this->contract();

        self::assertSame([], $contract->fieldPolicy->rules);

        $policy = new FieldPolicy(new FieldRule('notes', new PolicyRequirement('manage_options')));
        $restricted = $this->contract($policy);

        self::assertSame($policy, $restricted->fieldPolicy);
    }

    public function testHandlerReferencesRejectEmptyAndUntrimmedServiceIds(): void
    {
        try {
            new CapabilityHandlerReference('');
        } catch (\InvalidArgumentException $failure) {
            self::assertStringContainsString('non-empty', $failure->getMessage());
        }

        try {
            new CapabilityHandlerReference(' settings.get');
        } catch (\InvalidArgumentException $failure) {
            self::assertStringContainsString('trimmed', $failure->getMessage());

            return;
        }

        self::fail('A handler service id with leading whitespace must be refused.');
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

    private function contract(?FieldPolicy $fieldPolicy = null): CapabilityContract
    {
        $arguments = [
            CapabilityKey::fromString('settings.get@v1'),
            new CapabilityHandlerReference('settings.get'),
            new SchemaReference('settings/get-input.json'),
            new SchemaReference('settings/get-output.json'),
            new PolicyRequirement('settings.read'),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(true, true), true),
        ];

        return $fieldPolicy === null
            ? new CapabilityContract(...$arguments)
            : new CapabilityContract(...$arguments, fieldPolicy: $fieldPolicy);
    }
}
