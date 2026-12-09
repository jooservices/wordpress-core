<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Client;

use JOOservices\Core\Client\JsonValue;
use PHPUnit\Framework\TestCase;

/**
 * The readings every generator takes from a decoded document.
 *
 * A decoded document is not a shape: it is whatever was in the file. These tests hold
 * what each reading answers when the document is not what the reader hoped for, because
 * that is the case a generator must survive without inventing a value.
 */
final class JsonValueTest extends TestCase
{
    public function testAPathOfNestedMembersAnswersTheValueAtIt(): void
    {
        $document = ['info' => ['title' => 'Core', 'version' => '1.0.0']];

        self::assertSame('Core', JsonValue::at($document, 'info', 'title'));
        self::assertSame(['title' => 'Core', 'version' => '1.0.0'], JsonValue::at($document, 'info'));
    }

    public function testAMemberTheDocumentDoesNotHoldIsNothing(): void
    {
        self::assertNull(JsonValue::at(['info' => []], 'info', 'title'));
        self::assertNull(JsonValue::at(['info' => []], 'paths'));
    }

    public function testAPathThatRunsThroughAValueThatIsNotAMapStopsThere(): void
    {
        // Following a path into a scalar would read a character of a string as a member.
        self::assertNull(JsonValue::at(['info' => 'Core'], 'info', 'title'));
        self::assertNull(JsonValue::at('not a document', 'info'));
    }

    public function testAMemberThatHoldsNullIsTheNullItHolds(): void
    {
        self::assertNull(JsonValue::at(['info' => null], 'info'));
    }

    public function testAMapIsReadWithItsNamesAsNames(): void
    {
        self::assertSame(['title' => 'Core'], JsonValue::map(['title' => 'Core']));
        // A JSON array decodes to integer keys, which are the names of its members.
        self::assertSame(['0' => 'first', '1' => 'second'], JsonValue::map(['first', 'second']));
    }

    public function testAValueThatIsNotAMapIsAnEmptyMap(): void
    {
        self::assertSame([], JsonValue::map('not a map'));
        self::assertSame([], JsonValue::map(null));
        self::assertSame([], JsonValue::map(true));
    }

    public function testTextIsTheStringTheDocumentHolds(): void
    {
        self::assertSame('Core', JsonValue::text('Core'));
        self::assertSame('Core', JsonValue::text('Core', 'fallback'));
    }

    public function testAnythingThatIsNotTextIsTheFallback(): void
    {
        // Nothing is cast: 7 where a title belongs is a defect, and "7" would hide it.
        self::assertSame('', JsonValue::text(7));
        self::assertSame('JOOservices Core', JsonValue::text(null, 'JOOservices Core'));
        self::assertSame('JOOservices Core', JsonValue::text(['Core'], 'JOOservices Core'));
    }
}
