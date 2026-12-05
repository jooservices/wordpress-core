<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Module\VersionOperator;
use PHPUnit\Framework\TestCase;

final class VersionOperatorTest extends TestCase
{
    public function testEachOperatorAcceptsAndRejects(): void
    {
        /** @var list<array{VersionOperator, int, bool}> $cases */
        $cases = [
            [VersionOperator::GreaterOrEqual, 1, true],
            [VersionOperator::GreaterOrEqual, 0, true],
            [VersionOperator::GreaterOrEqual, -1, false],
            [VersionOperator::Greater, 1, true],
            [VersionOperator::Greater, 0, false],
            [VersionOperator::LessOrEqual, 0, true],
            [VersionOperator::LessOrEqual, -1, true],
            [VersionOperator::LessOrEqual, 1, false],
            [VersionOperator::Less, -1, true],
            [VersionOperator::Less, 0, false],
            [VersionOperator::Equal, 0, true],
            [VersionOperator::Equal, 1, false],
            [VersionOperator::NotEqual, 1, true],
            [VersionOperator::NotEqual, 0, false],
        ];

        foreach ($cases as [$operator, $compared, $expected]) {
            self::assertSame($expected, $operator->matches($compared));
        }
    }
}
