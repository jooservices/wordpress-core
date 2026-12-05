<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use InvalidArgumentException;
use JOOservices\Core\Module\VersionRange;
use PHPUnit\Framework\TestCase;

final class VersionRangeTest extends TestCase
{
    public function testRangesMatchTheVersionsTheyClaim(): void
    {
        /** @var array<string, array{string, string, bool}> $cases */
        $cases = [
            'exact' => ['1.2.3', '1.2.3', true],
            'exact misses' => ['1.2.3', '1.2.4', false],
            'equals' => ['=1.2.3', '1.2.3', true],
            'equals misses' => ['=1.2.3', '1.2.2', false],
            'greater or equal on the bound' => ['>=1.0.0', '1.0.0', true],
            'greater or equal below' => ['>=1.0.0', '0.9.9', false],
            'greater above' => ['>1.0.0', '1.0.1', true],
            'greater on the bound' => ['>1.0.0', '1.0.0', false],
            'less or equal on the bound' => ['<=1.0.0', '1.0.0', true],
            'less or equal above' => ['<=1.0.0', '1.0.1', false],
            'less below' => ['<1.0.0', '0.9.9', true],
            'less on the bound' => ['<1.0.0', '1.0.0', false],
            'not equal' => ['!=1.2.3', '1.2.4', true],
            'not equal misses' => ['!=1.2.3', '1.2.3', false],
            'star' => ['*', '0.0.0', true],
            'star high' => ['*', '99.0.0', true],
            'major wildcard' => ['1.*', '1.9.9', true],
            'major wildcard x' => ['1.x', '1.0.0', true],
            'major wildcard X' => ['1.X', '1.2.3', true],
            'major wildcard misses' => ['1.*', '2.0.0', false],
            'minor wildcard' => ['1.2.*', '1.2.9', true],
            'minor wildcard x' => ['1.2.x', '1.2.0', true],
            'minor wildcard X' => ['1.2.X', '1.2.3', true],
            'minor wildcard misses' => ['1.2.*', '1.3.0', false],
            'caret release' => ['^1.2.3', '1.9.0', true],
            'caret release misses the next major' => ['^1.2.3', '2.0.0', false],
            'caret release misses below' => ['^1.2.3', '1.2.2', false],
            'caret minor' => ['^1.2', '1.2.0', true],
            'caret major' => ['^1', '1.9.9', true],
            'caret major misses' => ['^1', '2.0.0', false],
            'caret zero minor' => ['^0.1', '0.1.9', true],
            'caret zero minor misses' => ['^0.1', '0.2.0', false],
            'caret zero minor patch' => ['^0.1.2', '0.1.2', true],
            'caret zero minor patch misses' => ['^0.1.2', '0.2.0', false],
            'caret zero only' => ['^0', '0.9.9', true],
            'caret zero only misses' => ['^0', '1.0.0', false],
            'caret double zero' => ['^0.0', '0.0.9', true],
            'caret double zero misses' => ['^0.0', '0.1.0', false],
            'caret zero patch' => ['^0.0.3', '0.0.3', true],
            'caret zero patch misses' => ['^0.0.3', '0.0.4', false],
            'tilde patch' => ['~1.2.3', '1.2.9', true],
            'tilde patch misses' => ['~1.2.3', '1.3.0', false],
            'tilde minor' => ['~1.2', '1.9.0', true],
            'tilde minor misses' => ['~1.2', '2.0.0', false],
            'tilde major' => ['~1', '1.0.0', true],
            'tilde major misses' => ['~1', '2.0.0', false],
            'tilde zero minor' => ['~0.1', '0.9.9', true],
            'tilde zero minor misses' => ['~0.1', '1.0.0', false],
            'tilde zero patch' => ['~0.1.2', '0.1.9', true],
            'tilde zero patch misses' => ['~0.1.2', '0.2.0', false],
            'and both match' => ['>=1.0.0 <2.0.0', '1.5.0', true],
            'and comma' => ['>=1.0.0,<2.0.0', '1.5.0', true],
            'and spaced comma' => ['>=1.0.0 , <2.0.0', '1.5.0', true],
            'and spaced operator' => ['>= 1.0.0 < 2.0.0', '1.5.0', true],
            'and first fails' => ['<1.0.0 >=0.0.0', '2.0.0', false],
            'and second fails' => ['>=1.0.0 <2.0.0', '2.0.0', false],
            'or first matches' => ['1.0.0 || 2.0.0', '1.0.0', true],
            'or second matches' => ['^1.0 || ^2.0', '2.1.0', true],
            'or tight spacing' => ['^1.0||^2.0', '2.0.0', true],
            'or neither matches' => ['1.0.0 || 2.0.0', '3.0.0', false],
            'nine digits' => ['999999999.0.0', '999999999.0.0', true],
            'zero version' => ['0.0.0', '0.0.0', true],
        ];

        foreach ($cases as $label => [$range, $version, $expected]) {
            self::assertSame($expected, VersionRange::matches($range, $version), $label);
        }
    }

    public function testAMalformedRangeIsRefused(): void
    {
        $ranges = [
            '',
            '   ',
            '||',
            '^1.0.0 ||',
            '|| ^1.0.0',
            '1.0.0 || || 2.0.0',
            '1.0.0,',
            '1.0.0>=2.0.0',
            'foo',
            '^',
            '1.2',
            '1',
            '>=1.2',
            '>=*',
            '=*',
            '1.*.*',
            '1.*.2',
            '1.x.0',
            '^1.*',
            '~1.*',
            '>=1.2.*',
            '1.2.3.4',
            '01.2.3',
            '1.02.3',
            '1.2.03',
            'v1.2.3',
            '1.2.3-beta',
            '==1.0.0',
            '~>1.0.0',
            '1000000000.0.0',
            '*1',
            '>= 1.2',
        ];

        foreach ($ranges as $range) {
            $refused = false;

            try {
                VersionRange::matches($range, '1.0.0');
            } catch (InvalidArgumentException $exception) {
                $refused = true;
                self::assertStringContainsString($range === '' ? 'not valid' : trim($range), $exception->getMessage());
            }

            self::assertTrue($refused, $range === '' ? 'empty' : $range);
        }
    }

    public function testAMalformedVersionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        VersionRange::matches('1.0.0', '1.2');
    }
}
