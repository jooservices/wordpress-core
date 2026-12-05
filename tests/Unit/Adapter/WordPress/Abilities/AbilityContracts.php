<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Abilities;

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

final class AbilityContracts
{
    public static function make(
        string $key = 'profile.get@v1',
        string $policy = 'read',
        SideEffectClass $sideEffect = SideEffectClass::PURE,
        IdempotencyRule $idempotency = IdempotencyRule::IDEMPOTENT,
        bool $enabled = true,
        bool $showInRest = true,
        string $input = 'input.json',
        string $output = 'output.json',
    ): CapabilityContract {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference('joos.test.handler'),
            new SchemaReference($input),
            new SchemaReference($output),
            new PolicyRequirement($policy),
            $sideEffect,
            TransactionMode::NONE,
            $idempotency,
            new ExposureFlags(true, new AbilityExposure($enabled, $showInRest), false),
        );
    }
}
