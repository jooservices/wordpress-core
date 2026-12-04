<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

use InvalidArgumentException;

final readonly class AbilityExposure
{
    public function __construct(
        public bool $enabled,
        public bool $showInRest,
    ) {
        if ($showInRest && !$enabled) {
            throw new InvalidArgumentException(
                'Abilities cannot be shown in REST when Abilities exposure is disabled.',
            );
        }
    }
}
