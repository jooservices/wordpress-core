<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Capability\Contract\CapabilityContract;

/**
 * A capability is private unless it declares the reserved policy name below. There is no
 * WordPress capability by that name for an anonymous visitor to hold, so a public capability
 * has to say so on its contract; nothing becomes public by omission.
 */
final class PublicAccess
{
    public const POLICY = 'public';

    public static function allows(CapabilityContract $capability): bool
    {
        return $capability->requiredPolicy->name === self::POLICY;
    }
}
