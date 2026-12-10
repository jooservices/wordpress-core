<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pagination;

use JOOservices\Core\Capability\Pagination\PageRequest;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What every list handler reads from the paging layer, read the one way.
 */
final class PageRequestTest extends TestCase
{
    public function testTheFirstPageHasNoPositionAndTheLimitItWasGiven(): void
    {
        $request = PageRequest::from([PagedExecution::AFTER => null, PagedExecution::LIMIT => 25]);

        self::assertSame(25, $request->limit);
        self::assertNull($request->afterRowId());
    }

    public function testAPositionThatIsARowIdIsReadAsAnInteger(): void
    {
        $request = PageRequest::from([PagedExecution::AFTER => '41', PagedExecution::LIMIT => 5, 'other' => 'x']);

        self::assertSame(41, $request->afterRowId());
    }

    public function testTheMembersOfTheCallersOwnQueryTravelWithTheRequest(): void
    {
        // A list handler with filters reads them from here, so it never has to ask
        // whether the input it was given is an object: that was settled once, above.
        $request = PageRequest::from([PagedExecution::AFTER => null, PagedExecution::LIMIT => 5, 'actor' => 'user:7']);

        self::assertSame('user:7', $request->members['actor'] ?? null);
        self::assertSame(5, $request->members[PagedExecution::LIMIT] ?? null);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function inputsThePagingLayerWouldNotGive(): array
    {
        return [
            'not an object' => ['text'],
            'no members' => [[]],
            'no position' => [[PagedExecution::LIMIT => 10]],
            'no limit' => [[PagedExecution::AFTER => null]],
            'a position that is not text' => [[PagedExecution::AFTER => 7, PagedExecution::LIMIT => 10]],
            'a limit that is not a number' => [[PagedExecution::AFTER => null, PagedExecution::LIMIT => '10']],
            'a limit below one' => [[PagedExecution::AFTER => null, PagedExecution::LIMIT => 0]],
        ];
    }

    #[DataProvider('inputsThePagingLayerWouldNotGive')]
    public function testAnInputThePagingLayerWouldNotGiveIsAFaultNotAGuess(mixed $input): void
    {
        $this->expectException(ProblemException::class);

        try {
            PageRequest::from($input);
        } catch (ProblemException $fault) {
            self::assertSame('joos.internal', $fault->problemCode());
            throw $fault;
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function positionsThatAreNotRowIds(): array
    {
        return [
            'letters' => ['abc'],
            'zero' => ['0'],
            'negative' => ['-4'],
            'a fraction' => ['1.5'],
            'empty' => [''],
        ];
    }

    #[DataProvider('positionsThatAreNotRowIds')]
    public function testAPositionThatIsNotARowIdWasNeverHandedOutByThisList(string $position): void
    {
        $request = PageRequest::from([PagedExecution::AFTER => $position, PagedExecution::LIMIT => 5]);

        $this->expectException(ProblemException::class);
        $request->afterRowId();
    }
}
