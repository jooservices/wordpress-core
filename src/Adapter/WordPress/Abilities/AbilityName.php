<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Abilities;

use JOOservices\Core\Capability\Contract\CapabilityKey;

/**
 * The WordPress name of a capability's ability: the Core namespace, the capability name
 * with its separators made hyphens, and the version, so two versions of one capability can
 * both be exposed. WordPress accepts lowercase letters, digits and hyphens on each side of
 * a single slash, which every valid capability key reduces to.
 */
final class AbilityName
{
    public const NAMESPACE = 'joos';

    public static function for(CapabilityKey $key): string
    {
        return sprintf(
            '%s/%s-v%d',
            self::NAMESPACE,
            strtr($key->name, ['.' => '-', '_' => '-']),
            $key->version,
        );
    }
}
