<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\OpenApi;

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
use JOOservices\Core\Capability\Pagination\Pagination;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\Fixtures\StaticCapabilityHandler;

/**
 * Builds the contracts and registries the OpenAPI generator and its gates read.
 */
final class Fixtures
{
    public const HANDLER = StaticCapabilityHandler::class;

    public static function contract(
        string $key,
        bool $rest = true,
        bool $abilities = false,
        string $input = 'input.json',
        string $output = 'output.json',
        SideEffectClass $sideEffect = SideEffectClass::PURE,
        ?Pagination $pagination = null,
    ): CapabilityContract {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference(self::HANDLER),
            new SchemaReference($input),
            new SchemaReference($output),
            new PolicyRequirement('public'),
            $sideEffect,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags($rest, new AbilityExposure($abilities, false), false),
            pagination: $pagination,
        );
    }

    public static function registry(CapabilityContract ...$contracts): CapabilityRegistry
    {
        $registry = new CapabilityRegistry();
        $handlers = new RuntimeContainer([
            new ServiceDefinition(self::HANDLER, self::HANDLER, [[]]),
        ]);

        foreach ($contracts as $contract) {
            $registry->register($contract, $handlers);
        }

        return $registry;
    }
}
