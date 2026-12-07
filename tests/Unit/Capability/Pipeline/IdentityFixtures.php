<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\FieldPolicy;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\Fixtures\StaticCapabilityHandler;

final class IdentityFixtures
{
    public static function contract(
        string $policy,
        ?FieldPolicy $fieldPolicy = null,
        string $key = 'profile.get@v1',
    ): CapabilityContract {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference(StaticCapabilityHandler::class),
            new SchemaReference('profile/get-input.json'),
            new SchemaReference('profile/get-output.json'),
            new PolicyRequirement($policy),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(true, true), true),
            $fieldPolicy ?? new FieldPolicy(),
        );
    }

    public const REQUEST_ID = '0123456789abcdef0123456789abcdef';

    public static function context(string $policy, ?FieldPolicy $fieldPolicy = null): PipelineContext
    {
        return new PipelineContext(self::contract($policy, $fieldPolicy), [], self::REQUEST_ID);
    }

    public static function handlerContainer(): RuntimeContainer
    {
        return new RuntimeContainer([
            new ServiceDefinition(StaticCapabilityHandler::class, StaticCapabilityHandler::class, [[]]),
        ]);
    }
}
