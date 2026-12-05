<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Abilities;

use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;

/**
 * The three annotations the Abilities API defines, derived from the contract so a client
 * can tell a read from a write without being told by hand.
 *
 * A write to this site is not called destructive: it can be undone by writing again. An
 * effect outside the site cannot, so it is. Only a rule that says the call is idempotent is
 * announced as idempotent; a key-required capability repeats safely only with its key.
 */
final class AbilityAnnotations
{
    /**
     * @return array{readonly: bool, destructive: bool, idempotent: bool}
     */
    public static function for(SideEffectClass $sideEffect, IdempotencyRule $idempotency): array
    {
        return [
            'readonly' => $sideEffect === SideEffectClass::PURE,
            'destructive' => $sideEffect === SideEffectClass::EXTERNAL || $sideEffect === SideEffectClass::MIXED,
            'idempotent' => $sideEffect === SideEffectClass::PURE || $idempotency === IdempotencyRule::IDEMPOTENT,
        ];
    }
}
