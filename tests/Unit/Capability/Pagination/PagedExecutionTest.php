<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pagination;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Capability\Pagination\Pagination;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use InvalidArgumentException;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\TestCase;

final class PagedExecutionTest extends TestCase
{
    public function testACapabilityThatDeclaresNoPagingIsPassedStraightThrough(): void
    {
        $rows = new RecordingRows(['a', 'b']);
        $execution = new PagedExecution($rows, new TestSigner());

        $response = $execution->process($this->context($this->contract(null), ['q' => 'x']));

        self::assertSame(['items' => ['a', 'b'], 'next' => null], $response->body);
        // No position and no limit were added: the handler was given what the caller sent.
        self::assertSame(['q' => 'x'], $rows->seen[0]);
    }

    public function testTheHandlerIsGivenAPositionAndALimitAndNeverACursor(): void
    {
        $rows = new RecordingRows(['a']);
        $execution = new PagedExecution($rows, new TestSigner());

        $execution->process($this->context($this->contract(), ['q' => 'x']));

        self::assertSame(['q' => 'x', 'after' => null, 'limit' => 2], $rows->seen[0]);
        self::assertArrayNotHasKey('cursor', $rows->seen[0]);
    }

    public function testACallerAskingForMoreThanTheMaximumGetsTheMaximum(): void
    {
        // The number is a request, and refusing it would make every client guess the limit.
        $rows = new RecordingRows(['a']);
        $execution = new PagedExecution($rows, new TestSigner());

        $execution->process($this->context($this->contract(), ['pageSize' => 5000]));

        self::assertSame(3, $rows->seen[0]['limit']);
    }

    public function testWalkingEveryPageReturnsEachRowOnceEvenWhenARowIsInsertedMidWalk(): void
    {
        // The position is the last row's key, not an offset, so a row inserted before the
        // walk reaches it cannot shift the rows that are still to come.
        $list = new InsertingList(['a', 'b', 'c', 'd']);
        $execution = new PagedExecution($list, new TestSigner());
        $contract = $this->contract(new Pagination(defaultSize: 2, maximumSize: 10));
        $seen = [];
        $cursor = null;
        $pages = 0;

        do {
            $input = $cursor === null ? [] : ['cursor' => $cursor];
            $body = $execution->process($this->context($contract, $input))->body;
            self::assertIsArray($body);
            $items = $body['items'];
            self::assertIsArray($items);
            $seen = [...$seen, ...$items];
            $cursor = $body['next'];
            // 'a1' is inserted after the first page is read, between 'a' and 'b'.
            $list->insertAfterFirstPage('a1');
            ++$pages;
        } while ($cursor !== null && $pages < 10);

        self::assertNull($cursor, 'The walk did not finish.');
        self::assertSame(['a', 'b', 'c', 'd'], $seen);
        self::assertSame(count($seen), count(array_unique($seen)));
    }

    public function testAHandlerThatStoppedAtAnEmptyPositionStillHandsOutACursor(): void
    {
        // A row whose key is the empty string is still a position. Reading '' as "there
        // is no next page" would end the walk at that row and hide every row after it,
        // and only null is allowed to say a page was the last one.
        $rows = new RecordingRows([''], '');
        $execution = new PagedExecution($rows, new TestSigner());
        $contract = $this->contract();

        $first = $execution->process($this->context($contract, []))->body;
        self::assertIsArray($first);
        $cursor = $first['next'];
        self::assertIsString($cursor);

        $execution->process($this->context($contract, ['cursor' => $cursor]));

        // The position the handler reported comes back to it unchanged.
        self::assertSame('', $rows->seen[1]['after']);
    }

    public function testACursorFromAnotherRequestIsRefusedRatherThanAnsweringTheWrongPage(): void
    {
        $execution = new PagedExecution(new RecordingRows(['a'], 'a'), new TestSigner());
        $contract = $this->contract();

        $first = $execution->process($this->context($contract, ['q' => 'one']))->body;
        self::assertIsArray($first);
        $cursor = $first['next'];
        self::assertIsString($cursor);

        $this->expectException(ProblemException::class);

        try {
            $execution->process($this->context($contract, ['q' => 'two', 'cursor' => $cursor]));
        } catch (ProblemException $refusal) {
            self::assertSame('joos.cursor.invalid', $refusal->problemCode());
            throw $refusal;
        }
    }

    public function testACursorThatIsNotAStringIsRefused(): void
    {
        $execution = new PagedExecution(new RecordingRows(['a']), new TestSigner());

        $this->expectException(ProblemException::class);
        $execution->process($this->context($this->contract(), ['cursor' => 7]));
    }

    public function testARefusalFromTheHandlerIsPassedThroughUntouched(): void
    {
        $execution = new PagedExecution(new RefusingRows(), new TestSigner());

        $response = $execution->process($this->context($this->contract(), []));

        self::assertSame('joos.forbidden', $response->problemCode);
    }

    public function testABodyWithoutANextMemberIsLeftAsItIs(): void
    {
        // A paginated capability that answered something else is not rewritten into a
        // shape it did not choose; its output schema is what judges it.
        $execution = new PagedExecution(new PlainBody(['total' => 3]), new TestSigner());

        self::assertSame(['total' => 3], $execution->process($this->context($this->contract(), []))->body);
    }

    public function testAnInputThatIsNotNamedMembersPagesFromTheStart(): void
    {
        // Validation refuses such an input long before this, so the only honest reading
        // left is that it carries no cursor and no size.
        $rows = new RecordingRows(['a']);
        $execution = new PagedExecution($rows, new TestSigner());

        $execution->process($this->context($this->contract(), []));
        $execution->process(new PipelineContext($this->contract(), 'not an object', 'request-1'));

        self::assertSame(['after' => null, 'limit' => 2], $rows->seen[1]);
    }

    public function testAnExecutionThatAnswersNothingIsAFaultAndNotAnEmptyPage(): void
    {
        // The execution stage is the last one, so standing aside produces no answer at
        // all; reporting that as a successful empty page would hide a capability that
        // silently does nothing.
        $paged = new PagedExecution(new SilentRows(), new TestSigner());
        $whole = new PagedExecution(new SilentRows(), new TestSigner());

        self::assertSame('joos.internal', $paged->process($this->context($this->contract(), []))->problemCode);
        self::assertSame(
            'joos.internal',
            $whole->process($this->context($this->contract(null), []))->problemCode,
        );
    }

    public function testAPageSizeMustBeAtLeastOneAndTheMaximumCannotBeBelowIt(): void
    {
        // A zero or negative page would make a walk never finish, and a maximum under the
        // default would make the default unreachable; neither should be expressible.
        foreach ([[0, 10], [-1, 10], [10, 9]] as [$default, $maximum]) {
            try {
                new Pagination($default, $maximum);
                self::fail('A page size of ' . $default . '/' . $maximum . ' was accepted.');
            } catch (InvalidArgumentException $refusal) {
                self::assertStringContainsString('page size', $refusal->getMessage());
            }
        }
    }

    public function testAnAskedForSizeBelowOneFallsBackToTheDefault(): void
    {
        $rows = new RecordingRows(['a']);
        $execution = new PagedExecution($rows, new TestSigner());

        $execution->process($this->context($this->contract(), ['pageSize' => 0]));

        self::assertSame(2, $rows->seen[0]['limit']);
    }

    public function testAPageSizeArrivingAsTextIsReadAsTheIntegerItNames(): void
    {
        // A query string and a command flag both carry the number as text. Reading it
        // as anything else would ignore the size the caller asked for.
        $rows = new RecordingRows(['a']);
        $execution = new PagedExecution($rows, new TestSigner());

        $execution->process($this->context($this->contract(), ['pageSize' => '5000']));
        $execution->process($this->context($this->contract(), ['pageSize' => 'nope']));

        self::assertSame(3, $rows->seen[0]['limit']);
        self::assertSame(2, $rows->seen[1]['limit']);
    }

    private function contract(?Pagination $pagination = new Pagination(2, 3)): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString('jobs.list@v1'),
            new CapabilityHandlerReference('jobs.list'),
            new SchemaReference('input.json'),
            new SchemaReference('output.json'),
            new PolicyRequirement('manage_options'),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(false, false), true),
            pagination: $pagination,
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    private function context(CapabilityContract $contract, array $input): PipelineContext
    {
        return new PipelineContext($contract, $input, 'request-1');
    }
}
