<?php

declare(strict_types=1);

namespace JOOservices\Core\Cache;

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
use JOOservices\Core\Capability\Registry\CapabilityProvider;

/**
 * The cache operations Core ships: a read, a write, a delete and a flush on the object
 * cache.
 *
 * Reading requires the same policy every authenticated user holds, so the refusal of
 * a group outside the allowlist is the allowlist and not the policy. Writing and
 * deleting are operator work and require the policy the contract declares.
 */
final class CacheCapabilities implements CapabilityProvider
{
    /**
     * The policy an actor must hold to read a cache entry. It is the least common
     * policy, so the allowlist decides what is readable rather than the role.
     */
    public const READ_POLICY = 'read';

    /**
     * The policy an actor must hold to write or remove a cache entry.
     */
    public const WRITE_POLICY = 'manage_options';

    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        $read = new PolicyRequirement(self::READ_POLICY);
        $write = new PolicyRequirement(self::WRITE_POLICY);
        $exposed = new ExposureFlags(true, new AbilityExposure(true, true), true);

        return [
            new CapabilityContract(
                CapabilityKey::fromString('cache.get@v1'),
                new CapabilityHandlerReference(CacheGetHandler::class),
                new SchemaReference('schemas/cache/get-input.json'),
                new SchemaReference('schemas/cache/get-output.json'),
                $read,
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                $exposed,
            ),
            new CapabilityContract(
                CapabilityKey::fromString('cache.set@v1'),
                new CapabilityHandlerReference(CacheSetHandler::class),
                new SchemaReference('schemas/cache/set-input.json'),
                new SchemaReference('schemas/cache/set-output.json'),
                $write,
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                $exposed,
            ),
            new CapabilityContract(
                CapabilityKey::fromString('cache.delete@v1'),
                new CapabilityHandlerReference(CacheDeleteHandler::class),
                new SchemaReference('schemas/cache/delete-input.json'),
                new SchemaReference('schemas/cache/delete-output.json'),
                $write,
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                $exposed,
            ),
            new CapabilityContract(
                CapabilityKey::fromString('cache.flush@v1'),
                new CapabilityHandlerReference(CacheFlushHandler::class),
                new SchemaReference('schemas/cache/flush-input.json'),
                new SchemaReference('schemas/cache/flush-output.json'),
                $write,
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                // A second flush finds the group already empty, so repeating it is not
                // the same request answered twice.
                IdempotencyRule::NONE,
                $exposed,
            ),
        ];
    }
}
