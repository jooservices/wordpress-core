<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

use InvalidArgumentException;

/**
 * One output field and the policy an actor needs to see it.
 */
final readonly class FieldRule
{
    public function __construct(public string $field, public PolicyRequirement $requirement)
    {
        if ($field === '' || $field !== trim($field)) {
            throw new InvalidArgumentException('A field name cannot be empty or padded with whitespace.');
        }
    }
}
