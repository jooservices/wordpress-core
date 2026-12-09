<?php

declare(strict_types=1);

namespace JOOservices\Core\Tokens;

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
 * The two token operations Core ships: issue one, and take it back.
 *
 * Both require manage_options, because a token acts as an account and handing one out,
 * or taking one away, is an administrative act. Neither is exposed to the Abilities API:
 * an ability is a tool for an agent, and a tool that mints credentials is not one to put
 * in front of a model.
 */
final class TokenCapabilities implements CapabilityProvider
{
    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        $policy = new PolicyRequirement('manage_options');
        $exposure = new ExposureFlags(true, new AbilityExposure(false, false), true);

        return [
            new CapabilityContract(
                CapabilityKey::fromString('token.issue@v1'),
                new CapabilityHandlerReference(TokenIssueHandler::class),
                new SchemaReference('schemas/tokens/issue-input.json'),
                new SchemaReference('schemas/tokens/issue-output.json'),
                $policy,
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                // Issuing twice is two tokens, never one answered twice: the plaintext of
                // the first is gone, so a repeat cannot be the same answer.
                IdempotencyRule::NONE,
                $exposure,
            ),
            new CapabilityContract(
                CapabilityKey::fromString('token.revoke@v1'),
                new CapabilityHandlerReference(TokenRevokeHandler::class),
                new SchemaReference('schemas/tokens/revoke-input.json'),
                new SchemaReference('schemas/tokens/revoke-output.json'),
                $policy,
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                // Revoking a token that is already revoked is the same state afterwards,
                // which is what makes a repeat safe.
                IdempotencyRule::IDEMPOTENT,
                $exposure,
            ),
        ];
    }
}
