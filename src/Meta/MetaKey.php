<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

/**
 * One meta key on an object, with what WordPress says about it.
 *
 * The registered and protected flags are part of the answer rather than checks a
 * caller makes afterwards, because both are WordPress's own and can change with a
 * site filter; reading them beside the key keeps one answer from disagreeing with
 * another call made a moment later.
 */
final readonly class MetaKey
{
    public function __construct(
        public string $key,
        public bool $registered,
        public bool $protected,
    ) {
    }
}
