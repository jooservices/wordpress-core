<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Registry;

use JOOservices\Core\Capability\Contract\CapabilityContract;

/**
 * One area of Core declaring the capabilities it ships.
 *
 * Each area owns its own list, so adding an operation touches that area and the one
 * line that names its provider, rather than a single file every area edits at once.
 * The declaration stays one truth: the same provider answers the build-time gates and
 * the kernel's registration.
 */
interface CapabilityProvider
{
    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array;
}
