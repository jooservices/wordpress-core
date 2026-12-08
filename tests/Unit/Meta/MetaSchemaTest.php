<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Container\CoreServiceGraph;
use JOOservices\Core\Meta\MetaCapabilities;
use PHPUnit\Framework\TestCase;

/**
 * The object type is an enumeration on the schema, so an unknown type fails validation
 * and the adapter is never asked. The id accepts the integer a JSON body carries and
 * the digits a query string carries.
 */
final class MetaSchemaTest extends TestCase
{
    public function testTheSchemaEnumeratesTheSameObjectTypesTheCapabilityNames(): void
    {
        foreach (
            [
                'get-input.json',
                'get-output.json',
                'set-input.json',
                'set-output.json',
                'delete-input.json',
                'delete-output.json',
            ] as $file
        ) {
            self::assertSame(MetaCapabilities::OBJECT_TYPES, $this->enumeratedTypes($file));
        }
    }

    public function testAnUnknownObjectTypeIsRejectedByTheSchema(): void
    {
        $input = ['object_type' => 'blog', 'object_id' => 4, 'key' => 'joos_note'];

        self::assertSame(['/object_type'], $this->pointers('schemas/meta/get-input.json', $input));
        self::assertSame(
            ['/object_type'],
            $this->pointers('schemas/meta/set-input.json', $input + ['value' => 'Ada']),
        );
        self::assertSame(
            ['/object_type'],
            $this->pointers('schemas/meta/list-input.json', ['object_type' => 'blog', 'object_id' => 4]),
        );
        self::assertSame(
            ['/object_type'],
            $this->pointers('schemas/meta/delete-input.json', $input),
        );
    }

    public function testEachDeclaredObjectTypeIsAcceptedWithEitherShapeOfId(): void
    {
        foreach (MetaCapabilities::OBJECT_TYPES as $type) {
            self::assertSame([], $this->pointers('schemas/meta/get-input.json', [
                'object_type' => $type,
                'object_id' => 4,
                'key' => 'joos_note',
            ]));
            self::assertSame([], $this->pointers('schemas/meta/set-input.json', [
                'object_type' => $type,
                'object_id' => '4',
                'key' => 'joos_note',
                'value' => null,
            ]));
            self::assertSame([], $this->pointers('schemas/meta/list-input.json', [
                'object_type' => $type,
                'object_id' => 4,
            ]));
            self::assertSame([], $this->pointers('schemas/meta/delete-input.json', [
                'object_type' => $type,
                'object_id' => '4',
                'key' => 'joos_note',
            ]));
        }
    }

    public function testAnIdTheTransportsCannotBothCarryIsRejected(): void
    {
        foreach ([0, -1, '0', '01', '', 1.5, true, '1234567890123456789'] as $objectId) {
            self::assertNotSame([], $this->pointers('schemas/meta/get-input.json', [
                'object_type' => 'post',
                'object_id' => $objectId,
                'key' => 'joos_note',
            ]));
        }

        self::assertSame([], $this->pointers('schemas/meta/get-input.json', [
            'object_type' => 'post',
            'object_id' => '100000000000000000',
            'key' => str_repeat('k', 255),
        ]));
    }

    public function testASetRequiresAValueAndMayStoreNull(): void
    {
        self::assertNotSame([], $this->pointers('schemas/meta/set-input.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
        ]));
        self::assertSame([], $this->pointers('schemas/meta/set-input.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
            'value' => null,
        ]));
        self::assertNotSame([], $this->pointers('schemas/meta/get-input.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
            'extra' => true,
        ]));
        self::assertNotSame([], $this->pointers('schemas/meta/delete-input.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
            'extra' => true,
        ]));
    }

    public function testADeleteRefusesAValueWordPressTreatsAsNoValue(): void
    {
        foreach ([null, '', false] as $value) {
            self::assertNotSame([], $this->pointers('schemas/meta/delete-input.json', [
                'object_type' => 'post',
                'object_id' => 4,
                'key' => 'joos_note',
                'value' => $value,
            ]));
        }

        self::assertSame([], $this->pointers('schemas/meta/delete-input.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
        ]));
        self::assertSame([], $this->pointers('schemas/meta/delete-input.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
            'value' => 0,
        ]));
        self::assertSame([], $this->pointers('schemas/meta/delete-input.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
            'value' => '0',
        ]));
    }

    public function testTheAnswerKeepsTheIdAsAnInteger(): void
    {
        self::assertSame([], $this->pointers('schemas/meta/get-output.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
            'value' => null,
        ]));
        self::assertNotSame([], $this->pointers('schemas/meta/get-output.json', [
            'object_type' => 'post',
            'object_id' => '4',
            'key' => 'joos_note',
            'value' => null,
        ]));
        self::assertSame([], $this->pointers('schemas/meta/set-output.json', [
            'object_type' => 'comment',
            'object_id' => 4,
            'key' => 'joos_note',
            'value' => 'Ada',
            'changed' => false,
        ]));
        self::assertSame([], $this->pointers('schemas/meta/list-output.json', [
            'items' => [
                ['key' => 'joos_note', 'registered' => true, 'protected' => false],
            ],
            'next' => null,
        ]));
        self::assertNotSame([], $this->pointers('schemas/meta/list-output.json', [
            'items' => [['key' => 'joos_note']],
            'next' => null,
        ]));
        self::assertSame([], $this->pointers('schemas/meta/delete-output.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
            'scope' => 'value',
            'value' => 'Ada',
            'deleted' => true,
        ]));
        self::assertSame([], $this->pointers('schemas/meta/delete-output.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
            'scope' => 'key',
            'value' => null,
            'deleted' => false,
        ]));
        self::assertNotSame([], $this->pointers('schemas/meta/delete-output.json', [
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
            'scope' => 'all',
            'value' => null,
            'deleted' => true,
        ]));
    }

    /**
     * @return list<string>
     */
    private function enumeratedTypes(string $file): array
    {
        $properties = $this->document($file)['properties'] ?? null;
        self::assertIsArray($properties);
        $objectType = $properties['object_type'] ?? null;
        self::assertIsArray($objectType);
        $enum = $objectType['enum'] ?? null;
        self::assertIsArray($enum);

        $types = [];

        foreach ($enum as $type) {
            self::assertIsString($type);
            $types[] = $type;
        }

        return $types;
    }

    /**
     * @return array<string, mixed>
     */
    private function document(string $file): array
    {
        $json = file_get_contents(dirname(__DIR__, 3) . '/schemas/meta/' . $file);
        self::assertIsString($json);
        $decoded = json_decode($json, true);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @return list<string>
     */
    private function pointers(string $schema, mixed $payload): array
    {
        $loader = CoreServiceGraph::schemaLoader();
        $pointers = [];

        foreach ((new SchemaValidator($loader))->validate($payload, $loader->load($schema)) as $violation) {
            $pointers[] = $violation->pointer;
        }

        return $pointers;
    }
}
