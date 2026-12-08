<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

use stdClass;

/**
 * One meta key a module declares, with the shape Core validates every write against.
 *
 * The schema is the value's JSON Schema as the decoded document, so the one declaration
 * feeds both the validation stage and the WordPress registration. It is not read twice
 * into two shapes that could drift apart.
 */
final readonly class MetaKeyDeclaration
{
    public function __construct(
        public string $key,
        public string $objectType,
        public bool $single,
        public stdClass $schema,
    ) {
    }
}
