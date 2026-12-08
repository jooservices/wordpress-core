<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

use stdClass;

/**
 * The declared meta keys, indexed by object type and key.
 *
 * The validation stage reads a declared value schema from here, so a meta.set can judge
 * the value against the shape its owner declared once. Registering the key with WordPress
 * is the registrar's job, kept apart so this class has no WordPress dependency; the two
 * are filled together at boot so a key is never validated but unregistered, or the reverse.
 */
final class MetaKeySchemas
{
    /** @var array<string, MetaKeyDeclaration> keyed by object type and key */
    private array $declarations = [];

    public function register(MetaKeyDeclaration $declaration): void
    {
        $this->declarations[$declaration->objectType . "\0" . $declaration->key] = $declaration;
    }

    /**
     * The declared value schema, or null when no module declared that key for that object.
     */
    public function schemaFor(string $objectType, string $key): ?stdClass
    {
        return $this->declarations[$objectType . "\0" . $key]->schema ?? null;
    }

    /**
     * Every declaration held, so a caller that registers them all can walk one list.
     *
     * @return list<MetaKeyDeclaration>
     */
    public function declarations(): array
    {
        return array_values($this->declarations);
    }
}
