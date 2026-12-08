<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Meta;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaKeyDeclaration;
use JOOservices\Core\Meta\MetaKeyRegistrar;
use stdClass;

/**
 * Registers a declared meta key through WordPress's own register_meta call.
 *
 * The type WordPress stores is read from the declared schema's "type" keyword, because
 * register_meta needs one of its six type names rather than the schema itself. The key is
 * registered single or multi exactly as the declaration says, and never shown in REST:
 * Core's own capabilities are the read and write surface.
 */
final readonly class WordPressMetaKeyRegistrar implements MetaKeyRegistrar
{
    public function register(MetaKeyDeclaration $declaration): void
    {
        $registered = \register_meta($declaration->objectType, $declaration->key, [
            'type' => $this->type($declaration->schema),
            'single' => $declaration->single,
            'show_in_rest' => false,
        ]);

        if ($registered !== true) {
            throw new ProblemException('joos.internal');
        }
    }

    /**
     * The WordPress type name for a declared schema. A single "type" keyword is passed
     * through when it is one of the six WordPress accepts; anything else, a union type or
     * no type at all, falls back to "string", WordPress's own default, because the schema
     * already constrains the value and the type is only what WordPress stores it as.
     *
     * The schema is the decoded document, so its keywords are properties of an object.
     */
    private function type(stdClass $schema): string
    {
        $type = $schema->type ?? null;

        return is_string($type)
            && in_array($type, ['string', 'boolean', 'integer', 'number', 'array', 'object'], true)
            ? $type
            : 'string';
    }
}
