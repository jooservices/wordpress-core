<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

use InvalidArgumentException;

final readonly class PolicyRequirement
{
    public function __construct(public string $name)
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A required policy identifier cannot be empty.');
        }
    }
}
