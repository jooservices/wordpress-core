<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

final readonly class ExposureFlags
{
    public function __construct(
        public bool $rest,
        public AbilityExposure $abilities,
        public bool $wpCli,
    ) {
    }
}
