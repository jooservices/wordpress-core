<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

use InvalidArgumentException;

final readonly class PolicyRequirement
{
    public function __construct(public string $name)
    {
        // The identifier is stored exactly as declared and compared for equality later,
        // so a padded name is refused rather than silently trimmed: trimming would make
        // the stored value disagree with what the caller declared.
        if ($name === '' || $name !== trim($name)) {
            throw new InvalidArgumentException(
                'A required policy identifier cannot be empty or padded with whitespace.',
            );
        }
    }
}
