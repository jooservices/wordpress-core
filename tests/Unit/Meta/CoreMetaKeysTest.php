<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Meta\CoreMetaKeys;
use PHPUnit\Framework\TestCase;

/**
 * The keys Core declares for itself. They are what a generated client can type on a
 * site with no module installed, so they are also what the OpenAPI document carries.
 */
final class CoreMetaKeysTest extends TestCase
{
    public function testAC1EachDeclarationCarriesItsObjectTypeCardinalityAndSchema(): void
    {
        foreach (CoreMetaKeys::declared() as $declaration) {
            self::assertNotSame('', $declaration->key);
            self::assertContains($declaration->objectType, ['post', 'term', 'user', 'comment']);
            self::assertNotSame([], get_object_vars($declaration->schema), $declaration->key);
        }
    }

    public function testAC3TheOpenApiComponentCarriesEveryDeclaredSchema(): void
    {
        $component = CoreMetaKeys::openApiSchemas()['DeclaredMetaValueSchemas'] ?? null;

        self::assertIsArray($component);
        self::assertSame('object', $component['type'] ?? null);
        $properties = $component['properties'] ?? null;
        self::assertIsArray($properties);

        foreach (CoreMetaKeys::declared() as $declaration) {
            $name = $declaration->objectType . '/' . $declaration->key;
            self::assertArrayHasKey($name, $properties);
            // declared() builds a fresh document each call, so the schemas are equal
            // rather than the same object.
            self::assertEquals($declaration->schema, $properties[$name]);
        }
    }

    public function testNoKeyIsDeclaredTwice(): void
    {
        $names = array_map(
            static fn ($declaration): string => $declaration->objectType . '/' . $declaration->key,
            CoreMetaKeys::declared(),
        );

        self::assertSame(array_values(array_unique($names)), $names);
    }
}
