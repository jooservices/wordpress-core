<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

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
 * The role operations Core ships.
 *
 * WordPress exposes no REST route for a role, so these four are how a role is created or
 * changed without PHP on the box. Reading needs list_users and every write needs
 * promote_users, the capabilities WordPress itself asks before it lets someone see or
 * change what users may do.
 */
final class RolesCapabilities implements CapabilityProvider
{
    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        return [
            self::contract(
                'role.create@v1',
                RoleCreateHandler::class,
                'create',
                'promote_users',
                SideEffectClass::LOCAL_WRITE,
                IdempotencyRule::NONE,
            ),
            self::contract(
                'role.get@v1',
                RoleGetHandler::class,
                'get',
                'list_users',
                SideEffectClass::PURE,
                IdempotencyRule::IDEMPOTENT,
            ),
            self::contract(
                'role.update@v1',
                RoleUpdateHandler::class,
                'update',
                'promote_users',
                SideEffectClass::LOCAL_WRITE,
                IdempotencyRule::IDEMPOTENT,
            ),
            self::contract(
                'role.delete@v1',
                RoleDeleteHandler::class,
                'delete',
                'promote_users',
                SideEffectClass::LOCAL_WRITE,
                IdempotencyRule::NONE,
            ),
            // The two capability operations share one pair of schemas, because the
            // request and the answer are the same shape whichever way the capability
            // moves; which way is the handler behind it.
            self::capabilityChange('capability.grant@v1', CapabilityChangeHandler::GRANT),
            self::capabilityChange('capability.revoke@v1', CapabilityChangeHandler::REVOKE),
            self::effective(),
        ];
    }

    /**
     * The effective read. Its policy is read, which every account holds, so any caller
     * can ask what it can do itself; reading another user needs list_users, and the
     * handler decides that after it has seen who is asking.
     */
    private static function effective(): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString('capability.effective@v1'),
            new CapabilityHandlerReference(CapabilityEffectiveHandler::class),
            new SchemaReference('schemas/capability/effective-input.json'),
            new SchemaReference('schemas/capability/effective-output.json'),
            new PolicyRequirement('read'),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(true, true), true),
        );
    }

    private static function capabilityChange(string $key, string $change): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference(CapabilityChangeHandler::class . '.' . $change),
            new SchemaReference('schemas/capability/change-input.json'),
            new SchemaReference('schemas/capability/change-output.json'),
            new PolicyRequirement('promote_users'),
            SideEffectClass::LOCAL_WRITE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(true, true), true),
        );
    }

    private static function contract(
        string $key,
        string $handler,
        string $schema,
        string $policy,
        SideEffectClass $sideEffect,
        IdempotencyRule $idempotency,
    ): CapabilityContract {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference($handler),
            new SchemaReference('schemas/roles/' . $schema . '-input.json'),
            new SchemaReference('schemas/roles/' . $schema . '-output.json'),
            new PolicyRequirement($policy),
            $sideEffect,
            TransactionMode::NONE,
            $idempotency,
            new ExposureFlags(true, new AbilityExposure(true, true), true),
        );
    }
}
