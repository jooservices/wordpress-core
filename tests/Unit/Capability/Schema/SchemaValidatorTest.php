<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Schema;

use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Capability\Schema\Violation;
use PHPUnit\Framework\TestCase;

final class SchemaValidatorTest extends TestCase
{
    private const BASE_URI = 'https://joos.test/schemas/';

    private const FIXTURES = __DIR__ . '/fixtures';

    private SchemaLoader $loader;

    private SchemaValidator $validator;

    protected function setUp(): void
    {
        $this->loader = new SchemaLoader(self::BASE_URI, self::FIXTURES);
        $this->validator = new SchemaValidator($this->loader);
    }

    public function testValidPayloadProducesNoViolations(): void
    {
        $violations = $this->validator->validate(
            ['name' => 'Alice', 'age' => 30, 'address' => ['street' => 'Main', 'zip' => '12345']],
            $this->loader->load('root.json'),
        );

        self::assertSame([], $violations);
    }

    public function testInvalidPayloadReportsEveryViolationWithItsPointer(): void
    {
        $violations = $this->validator->validate(
            ['name' => 'Al', 'age' => -5, 'address' => ['street' => 'Main', 'zip' => 'abc']],
            $this->loader->load('root.json'),
        );

        self::assertSame(
            ['/name', '/age', '/address/zip'],
            $this->pointers($violations),
        );

        self::assertSame('Minimum string length is 3, found 2', $this->message($violations, '/name'));
        self::assertSame('Number must be greater than or equal to 0', $this->message($violations, '/age'));
        self::assertSame('The string should match pattern: ^[0-9]{5}$', $this->message($violations, '/address/zip'));
    }

    public function testAViolationOfTheWholeDocumentPointsAtTheRoot(): void
    {
        $violations = $this->validator->validate(null, $this->loader->load('root.json'));

        // RFC 6901: the empty string is the whole document. "/" would be a property
        // whose name is empty.
        self::assertSame([''], $this->pointers($violations));
    }

    public function testDraft202012PrefixItemsValidates(): void
    {
        $schema = $this->loader->load('tuple.json');

        self::assertSame([], $this->validator->validate(['hello', 42], $schema));

        self::assertSame(
            ['/0', '/1'],
            $this->pointers($this->validator->validate([42, 'world'], $schema)),
        );
    }

    public function testADocumentTheLibraryCanUseIsNotRefused(): void
    {
        self::assertNull($this->validator->refusalOf((object) ['type' => 'integer'], 'declared/probe'));
    }

    public function testADocumentWithAKeywordTheLibraryRefusesIsNamedAsUnusable(): void
    {
        // The library parses a keyword the first time the schema judges something, so
        // this one compiles and would throw at the first write instead of here.
        $refusal = $this->validator->refusalOf((object) ['type' => 7], 'declared/probe');

        self::assertIsString($refusal);
        self::assertStringContainsString('type', $refusal);
    }

    public function testTheDocumentThatWasJudgedIsLeftAsItWas(): void
    {
        // Compiling names a document that does not name itself, and the caller keeps
        // this one to judge real values later: the probe must not leave its id behind.
        $document = (object) ['type' => 'integer'];

        $this->validator->refusalOf($document, 'declared/probe');

        self::assertSame(['type' => 'integer'], (array) $document);
    }

    /**
     * @param Violation[] $violations
     *
     * @return string[]
     */
    private function pointers(array $violations): array
    {
        return array_map(
            static fn (Violation $violation): string => $violation->pointer,
            $violations,
        );
    }

    /**
     * @param Violation[] $violations
     */
    private function message(array $violations, string $pointer): ?string
    {
        foreach ($violations as $violation) {
            if ($violation->pointer === $pointer) {
                return $violation->message;
            }
        }

        return null;
    }

    public function testAnUnexpectedPropertyIsReportedAtItsOwnPointer(): void
    {
        // additionalProperties fails on the object, so the violation used to arrive with
        // the object's pointer and the offending name only inside the sentence, which a
        // caller branching on paths could not act on.
        file_put_contents(
            self::FIXTURES . '/closed.json',
            '{"$schema":"https://json-schema.org/draft/2020-12/schema",'
            . '"$id":"https://joos.test/schemas/closed.json","type":"object",'
            . '"properties":{"name":{"type":"string"}},"additionalProperties":false}',
        );

        try {
            $violations = $this->validator->validate(
                ['name' => 'Ada', 'extra' => 1, 'other' => 2],
                $this->loader->load('closed.json'),
            );

            self::assertSame(['/extra', '/other'], $this->pointers($violations));

            foreach ($violations as $violation) {
                self::assertStringContainsString('Additional object properties', $violation->message);
            }
        } finally {
            unlink(self::FIXTURES . '/closed.json');
        }
    }
}
