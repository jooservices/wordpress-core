<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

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
use JOOservices\Core\Capability\Registry\CapabilityProvider;

/**
 * The meta operations Core ships: a read, a write, a list and a delete for every
 * object type.
 */
final class MetaCapabilities implements CapabilityProvider
{
    /**
     * The policy an actor must hold to read or write a key WordPress marks as
     * protected. It is the same policy both contracts require, so a caller who may
     * use the capability may use a protected key, and a caller who may not never
     * reaches the handler.
     */
    public const PROTECTED_KEY_POLICY = 'manage_options';

    /**
     * The object types the input schema enumerates, in the order it lists them.
     * An unknown type is a validation failure and never reaches the adapter.
     *
     * @var list<string>
     */
    public const OBJECT_TYPES = ['post', 'term', 'user', 'comment'];

    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        $policy = new PolicyRequirement(self::PROTECTED_KEY_POLICY);
        $exposed = new ExposureFlags(true, new AbilityExposure(true, true), true);

        return [
            new CapabilityContract(
                CapabilityKey::fromString('meta.get@v1'),
                new CapabilityHandlerReference(MetaGetHandler::class),
                new SchemaReference('schemas/meta/get-input.json'),
                new SchemaReference('schemas/meta/get-output.json'),
                $policy,
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                $exposed,
            ),
            new CapabilityContract(
                CapabilityKey::fromString('meta.set@v1'),
                new CapabilityHandlerReference(MetaSetHandler::class),
                new SchemaReference('schemas/meta/set-input.json'),
                new SchemaReference('schemas/meta/set-output.json'),
                $policy,
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                $exposed,
            ),
            new CapabilityContract(
                CapabilityKey::fromString('meta.list@v1'),
                new CapabilityHandlerReference(MetaListHandler::class),
                new SchemaReference('schemas/meta/list-input.json'),
                new SchemaReference('schemas/meta/list-output.json'),
                $policy,
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                $exposed,
                pagination: new Pagination(defaultSize: 50, maximumSize: 200),
            ),
            new CapabilityContract(
                CapabilityKey::fromString('meta.delete@v1'),
                new CapabilityHandlerReference(MetaDeleteHandler::class),
                new SchemaReference('schemas/meta/delete-input.json'),
                new SchemaReference('schemas/meta/delete-output.json'),
                $policy,
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                $exposed,
            ),
        ];
    }
}
