<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Contract;

use InvalidArgumentException;
use JOOservices\Core\Capability\Contract\SchemaReference;
use PHPUnit\Framework\TestCase;

final class SchemaReferenceTest extends TestCase
{
    public function testRetainsAFileNameRelativeToTheSchemaDirectory(): void
    {
        self::assertSame('input.json', (new SchemaReference('input.json'))->fileName);
        self::assertSame('settings/output.json', (new SchemaReference('settings/output.json'))->fileName);
    }

    public function testRejectsNamesOutsideOrAmbiguousWithinTheSchemaDirectory(): void
    {
        $invalidNames = [
            '',
            '/input.json',
            'C:/input.json',
            '../input.json',
            'settings/../input.json',
            './input.json',
            'settings//input.json',
            'settings\\input.json',
        ];

        foreach ($invalidNames as $invalidName) {
            $refused = false;

            try {
                new SchemaReference($invalidName);
            } catch (InvalidArgumentException) {
                $refused = true;
            }

            self::assertTrue($refused, sprintf('The schema name "%s" should have been refused.', $invalidName));
        }
    }
}
