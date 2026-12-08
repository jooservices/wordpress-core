<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

/**
 * The meta keys Core itself declares.
 *
 * A module declares its own through its manifest; Core has no manifest, so its own keys
 * live here, in the same MetaKeyDeclaration shape the manifest produces, and are registered
 * at boot by the same registrar. They are the keys the generated client can type without a
 * module installed, which is why their schemas also feed the OpenAPI document.
 */
final class CoreMetaKeys
{
    /**
     * @return list<MetaKeyDeclaration>
     */
    public static function declared(): array
    {
        return [
            new MetaKeyDeclaration(
                'joos_priority',
                'post',
                true,
                // The schema is flat, so a cast to an object is the whole document. A
                // nested schema would be written as a real JSON file and loaded instead.
                (object) ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
            ),
        ];
    }

    /**
     * The component the OpenAPI generator adds for each declared key, so the generated
     * client can type a value rather than treating it as unknown. The name is the object
     * type and key joined, which is what a caller already holds before it writes.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function openApiSchemas(): array
    {
        $properties = [];

        foreach (self::declared() as $declaration) {
            $properties[$declaration->objectType . '/' . $declaration->key] = $declaration->schema;
        }

        return [
            'DeclaredMetaValueSchemas' => [
                'type' => 'object',
                'description' => 'The value schemas of the meta keys Core declares.',
                'properties' => $properties,
            ],
        ];
    }
}
