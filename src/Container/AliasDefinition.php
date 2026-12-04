<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

/**
 * An alias of one service id to another in the compiled container.
 */
final readonly class AliasDefinition
{
    public function __construct(
        public string $id,
        public string $target,
    ) {
    }
}
