<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Client;

use JOOservices\Core\Client\TypeScriptTypes;
use PHPUnit\Framework\TestCase;

/**
 * One schema, written as the TypeScript type that describes the same values.
 *
 * What matters in every case below is that the type does not claim more than the schema
 * says: a type that promised a shape the schema allows to be anything would let a caller
 * send what Core refuses, and the compiler would say nothing.
 */
final class TypeScriptTypesTest extends TestCase
{
    public function testTheFourScalarsAreWrittenAsTheirTypeScriptNames(): void
    {
        self::assertSame('string', TypeScriptTypes::of(['type' => 'string']));
        self::assertSame('number', TypeScriptTypes::of(['type' => 'integer']));
        self::assertSame('number', TypeScriptTypes::of(['type' => 'number']));
        self::assertSame('boolean', TypeScriptTypes::of(['type' => 'boolean']));
        self::assertSame('null', TypeScriptTypes::of(['type' => 'null']));
    }

    public function testAMemberOfSeveralTypesIsWrittenAsTheUnionItIs(): void
    {
        self::assertSame('string | null', TypeScriptTypes::of(['type' => ['string', 'null']]));
    }

    public function testAListThatMayAlsoBeNullKeepsWhatItHolds(): void
    {
        // A member of several types takes the rest of its schema with it. Written as bare
        // type names, "array or null" lost its items and became unknown, and a caller
        // that had checked for null still could not call includes() on what was left.
        self::assertSame(
            'string[] | null',
            TypeScriptTypes::of(['type' => ['array', 'null'], 'items' => ['type' => 'string']]),
        );
        self::assertSame('unknown[] | null', TypeScriptTypes::of(['type' => ['array', 'null']]));
    }

    public function testAnObjectThatMayAlsoBeABooleanKeepsItsShape(): void
    {
        self::assertSame(
            "{\n        id: number;\n    } | boolean",
            TypeScriptTypes::of([
                'type' => ['object', 'boolean'],
                'required' => ['id'],
                'properties' => ['id' => ['type' => 'integer']],
            ]),
        );
        self::assertSame('Record<string, unknown> | boolean', TypeScriptTypes::of(['type' => ['object', 'boolean']]));
    }

    public function testASchemaThatNamesNoTypeConstrainsNothing(): void
    {
        self::assertSame('unknown', TypeScriptTypes::of([]));
        self::assertSame('unknown', TypeScriptTypes::of(['description' => 'The stored value.']));
        self::assertSame('unknown', TypeScriptTypes::of(['type' => 'something else']));
        self::assertSame('unknown', TypeScriptTypes::of(['type' => [7]]));
    }

    public function testABooleanSchemaDescribesNoShape(): void
    {
        self::assertSame('unknown', TypeScriptTypes::of(true));
        self::assertSame('unknown', TypeScriptTypes::of(false));
    }

    public function testAnObjectIsWrittenWithItsRequiredAndOptionalMembers(): void
    {
        $type = TypeScriptTypes::of([
            'type' => 'object',
            'required' => ['key'],
            'properties' => ['key' => ['type' => 'string'], 'value' => ['type' => 'integer']],
        ], 0);

        self::assertSame("{\n    key: string;\n    value?: number;\n};", $type . ';');
    }

    public function testAMemberNameThatIsNotAnIdentifierIsQuoted(): void
    {
        // A meta key or a setting name may hold a dot, and a bare dot in a type is a
        // syntax error rather than a member.
        $type = TypeScriptTypes::of([
            'type' => 'object',
            'required' => ['joos.priority'],
            'properties' => ['joos.priority' => ['type' => 'integer']],
        ], 0);

        self::assertStringContainsString("'joos.priority': number;", $type);
    }

    public function testAnObjectWithNoNamedMembersIsWrittenAsWhatItMayHold(): void
    {
        self::assertSame(
            'Record<string, boolean>',
            TypeScriptTypes::of(['type' => 'object', 'additionalProperties' => ['type' => 'boolean']]),
        );
        self::assertSame(
            'Record<string, unknown>',
            TypeScriptTypes::of(['type' => 'object', 'additionalProperties' => true]),
        );
        self::assertSame('Record<string, unknown>', TypeScriptTypes::of(['type' => 'object']));
        // A closed object with no members may hold nothing at all.
        self::assertSame(
            'Record<string, never>',
            TypeScriptTypes::of(['type' => 'object', 'additionalProperties' => false]),
        );
    }

    public function testAListIsWrittenAsAnArrayOfWhatItHolds(): void
    {
        self::assertSame('string[]', TypeScriptTypes::of(['type' => 'array', 'items' => ['type' => 'string']]));
        self::assertSame('unknown[]', TypeScriptTypes::of(['type' => 'array']));
    }

    public function testAListOfObjectsKeepsItsBracketsOutsideTheObject(): void
    {
        $type = TypeScriptTypes::of([
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'required' => ['path'],
                'properties' => ['path' => ['type' => 'string']],
            ],
        ], 0);

        self::assertStringStartsWith('({', $type);
        self::assertStringEndsWith('})[]', $type);
    }

    public function testAnObjectNestedInsideAnObjectIsIndentedUnderIt(): void
    {
        $type = TypeScriptTypes::of([
            'type' => 'object',
            'required' => ['inner'],
            'properties' => [
                'inner' => [
                    'type' => 'object',
                    'required' => ['deep'],
                    'properties' => ['deep' => ['type' => 'string']],
                ],
            ],
        ], 0);

        self::assertSame("{\n    inner: {\n        deep: string;\n    };\n}", $type);
    }

    public function testAPropertyListThatIsNotAMapOfSchemasIsReadAsFarAsItGoes(): void
    {
        // Nothing but a schema reaches this, so a member that is not one is a mistake
        // rather than a case to support: it is written as the unknown it describes.
        $type = TypeScriptTypes::of([
            'type' => 'object',
            'required' => 'not a list',
            'properties' => ['key' => 'not a schema'],
        ], 0);

        self::assertSame("{\n    key?: unknown;\n}", $type);
    }

    public function testASchemaHandedOverAsAnObjectIsReadLikeOne(): void
    {
        // The document is decoded as arrays here, but a schema that reached this from a
        // loader is a stdClass, and both describe the same values.
        $schema = (object) ['type' => 'object', 'required' => ['key'], 'properties' => (object) [
            'key' => (object) ['type' => 'string'],
        ]];

        self::assertSame("{\n    key: string;\n}", TypeScriptTypes::of($schema, 0));
    }
}
