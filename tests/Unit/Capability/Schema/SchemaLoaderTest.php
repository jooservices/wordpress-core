<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Schema;

use JOOservices\Core\Capability\Schema\Exception\InvalidSchemaException;
use JOOservices\Core\Capability\Schema\Exception\SchemaNotFoundException;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use Opis\JsonSchema\Schemas\BooleanSchema;
use Opis\JsonSchema\Schemas\ObjectSchema;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

final class SchemaLoaderTest extends TestCase
{
    private const BASE_URI = 'https://joos.test/schemas/';

    private const FIXTURES = __DIR__ . '/fixtures';

    public function testLoadCompilesAndCachesSchema(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $first = $loader->load('root.json');
        $second = $loader->load('root.json');

        self::assertInstanceOf(ObjectSchema::class, $first);
        self::assertSame($first, $second);
    }

    public function testLoadMissingFileThrowsSchemaNotFound(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $this->expectException(SchemaNotFoundException::class);
        $this->expectExceptionMessage('does-not-exist.json');

        $loader->load('does-not-exist.json');
    }

    public function testLoadInvalidJsonThrowsInvalidSchema(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('broken.json');

        $loader->load('broken.json');
    }

    public function testLoadNonSchemaDocumentThrowsInvalidSchema(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('array.json');

        $loader->load('array.json');
    }

    public function testLoadSchemaWithInvalidKeywordThrowsInvalidSchema(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('broken-keyword.json');

        $loader->load('broken-keyword.json');
    }

    public function testLoadSchemaWithInvalidIdThrowsInvalidSchema(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('invalid-id.json');

        $loader->load('invalid-id.json');
    }

    public function testLoadBooleanSchema(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $schema = $loader->load('true.json');

        self::assertInstanceOf(BooleanSchema::class, $schema);
    }

    public function testTheDocumentIsTheFileTheValidationStageReads(): void
    {
        // A caller that describes a capability is shown the document, not a compiled
        // schema. It comes from the same file, through the same name resolution, so a
        // description cannot drift from what the input is judged by.
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $document = $loader->document('closed-object.json');

        $onDisk = json_decode((string) file_get_contents(self::FIXTURES . '/closed-object.json'), false);
        self::assertEquals($onDisk, $document);
        // Reading it did not change what the loader compiles for validation.
        self::assertInstanceOf(ObjectSchema::class, $loader->load('closed-object.json'));
    }

    public function testADocumentThatIsABooleanSchemaIsRefused(): void
    {
        // "true" is a valid schema and describes nothing a caller could fill in, so a
        // description asking for the document is told the file is not one.
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('true.json');

        $loader->document('true.json');
    }

    public function testADocumentThatIsNotJsonAtAllIsRefused(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('broken.json');

        $loader->document('broken.json');
    }

    public function testAMissingDocumentIsRefusedAsNotFound(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $this->expectException(SchemaNotFoundException::class);
        $this->expectExceptionMessage('does-not-exist.json');

        $loader->document('does-not-exist.json');
    }

    public function testValidatorReturnsTheUnderlyingValidator(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        self::assertInstanceOf(Validator::class, $loader->validator());
    }
    public function testASchemaWithoutAnIdStillResolvesARelativeReference(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);
        $validator = new SchemaValidator($loader);

        $schema = $loader->load('no-id.json');

        self::assertSame(
            [],
            $validator->validate(['home' => ['street' => 'Main', 'zip' => '12345']], $schema),
        );

        $violations = $validator->validate(['home' => ['street' => 'Main', 'zip' => 'abc']], $schema);

        self::assertCount(1, $violations);
        self::assertSame('/home/zip', $violations[0]->pointer);
    }

    public function testASchemaNameWithACurrentDirectorySegmentLoads(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        self::assertSame($loader->load('address.json'), $loader->load('./address.json'));
    }

    public function testASchemaNameThatLeavesTheDirectoryIsRefused(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);

        $this->expectException(SchemaNotFoundException::class);
        $this->expectExceptionMessage('is outside the schema directory');

        $loader->load('../../../../composer.json');
    }

    public function testAMissingSchemaDirectoryIsRefused(): void
    {
        $loader = new SchemaLoader(self::BASE_URI, __DIR__ . '/fixtures-that-do-not-exist');

        $this->expectException(SchemaNotFoundException::class);
        $this->expectExceptionMessage('does not exist');

        $loader->load('root.json');
    }
}
