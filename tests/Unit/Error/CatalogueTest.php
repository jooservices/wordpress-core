<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Error;

use InvalidArgumentException;
use JOOservices\Core\Error\Catalogue;
use PHPUnit\Framework\TestCase;

final class CatalogueTest extends TestCase
{
    public function testEveryEntryIsWellFormed(): void
    {
        self::assertNotSame([], Catalogue::ENTRIES);

        foreach (Catalogue::ENTRIES as $code => $entry) {
            self::assertMatchesRegularExpression('/^joos\.[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$/', $code);
            self::assertNotSame('', $entry['title'], $code);
            self::assertNotSame('', $entry['detail'], $code);
            self::assertGreaterThanOrEqual(400, $entry['status'], $code);
            self::assertLessThanOrEqual(599, $entry['status'], $code);
        }
    }

    public function testDeclaresTheCodesTheRendererNeeds(): void
    {
        foreach (
            [
                'joos.validation_failed' => 422,
                'joos.unauthenticated' => 401,
                'joos.forbidden' => 403,
                'joos.not_found' => 404,
                'joos.conflict' => 409,
                'joos.rate_limited' => 429,
                'joos.adapter_failed' => 502,
                'joos.internal' => 500,
            ] as $code => $status
        ) {
            self::assertTrue(Catalogue::has($code), $code);
            self::assertSame($status, Catalogue::entry($code)['status'], $code);
        }
    }

    public function testTheDeclarationHasNoDuplicateCode(): void
    {
        $declaration = json_decode(
            (string) file_get_contents(__DIR__ . '/../../../src/Error/catalogue.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($declaration);

        $codes = array_map(
            static fn (mixed $entry): string => is_array($entry) && is_string($entry['code'] ?? null)
                ? $entry['code']
                : '',
            $declaration,
        );

        self::assertSame(array_values(array_unique($codes)), $codes);
        self::assertSame(array_keys(Catalogue::ENTRIES), $codes);
    }

    public function testUnknownCodeIsNotInTheCatalogue(): void
    {
        self::assertFalse(Catalogue::has('joos.nope'));

        $this->expectException(InvalidArgumentException::class);
        Catalogue::entry('joos.nope');
    }
}
