<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Schedule\EventArguments;
use PHPUnit\Framework\TestCase;

/**
 * The one place a caller's arguments become the list WordPress hashes.
 */
final class EventArgumentsTest extends TestCase
{
    public function testOrderAndTypesAreLeftUntouchedBecauseWordPressHashesSerialize(): void
    {
        $args = [1, '1', true, null, ['b' => 1, 'a' => 2]];

        self::assertSame($args, EventArguments::forWordPress($args));
        self::assertSame(md5(serialize([1])), EventArguments::signature([1]));
        self::assertNotSame(EventArguments::signature([1]), EventArguments::signature(['1']));
        self::assertNotSame(EventArguments::signature(['a', 'b']), EventArguments::signature(['b', 'a']));
    }

    public function testAnEmptyListIsAList(): void
    {
        self::assertSame([], EventArguments::forWordPress([]));
    }

    public function testArgumentsThatAreNotAnArrayAreAFault(): void
    {
        $this->expectException(ProblemException::class);

        try {
            EventArguments::forWordPress('1');
        } catch (ProblemException $fault) {
            self::assertSame('joos.internal', $fault->problemCode());
            throw $fault;
        }
    }

    public function testAnAssociativeArrayIsAFaultBecauseItWouldHashDifferentlyFromItsValues(): void
    {
        $this->expectException(ProblemException::class);

        try {
            EventArguments::forWordPress(['k' => 'v']);
        } catch (ProblemException $fault) {
            self::assertSame('joos.internal', $fault->problemCode());
            throw $fault;
        }
    }
}
