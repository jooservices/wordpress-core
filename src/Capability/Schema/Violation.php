<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Schema;

final class Violation
{
    public function __construct(
        public string $pointer,
        public string $message,
    ) {
    }
}
