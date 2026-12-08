<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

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
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Schedule\Recurrence;
use JOOservices\Core\Schedule\ScheduleCapabilities;
use JOOservices\Core\Schedule\ScheduledEvent;
use JOOservices\Core\Schedule\ScheduleListHandler;
use JOOservices\Core\Tests\Unit\Capability\Pagination\TestSigner;
use PHPUnit\Framework\TestCase;

/**
 * schedule.list@v1 answers events in a total order, a page at a time.
 */
final class ScheduleListHandlerTest extends TestCase
{
    public function testItListsEventsSoonestFirstWithTheirRecurrenceAndArguments(): void
    {
        $handler = $this->handler([
            new ScheduledEvent('later', ['x'], 'b', 500, new Recurrence('daily', 86400)),
            new ScheduledEvent('sooner', [], 'a', 100, null),
        ], 1000);

        $body = $handler->handle(['after' => null, 'limit' => 10]);

        $items = self::items($body);
        self::assertIsArray($body);
        self::assertNull($body['next']);
        self::assertSame(['sooner', 'later'], array_column($items, 'hook'));
        self::assertSame(['schedule' => 'daily', 'interval' => 86400], $items[1]['recurrence']);
        self::assertSame(['x'], $items[1]['args']);
    }

    public function testEachEventCarriesTheMeasuredDelayAgainstTheInjectedClock(): void
    {
        $handler = $this->handler([
            new ScheduledEvent('past', [], 'a', 100, null),
            new ScheduledEvent('future', [], 'b', 2000, null),
        ], 1000);

        $body = $handler->handle(['after' => null, 'limit' => 10]);

        $items = self::items($body);
        self::assertTrue($items[0]['overdue']);
        self::assertSame(900, $items[0]['overdueBy']);
        self::assertFalse($items[1]['overdue']);
        self::assertSame(0, $items[1]['overdueBy']);
    }

    public function testAPageStopsAtTheLimitAndNamesTheKeyOfItsLastRow(): void
    {
        $events = [
            new ScheduledEvent('a', [], 's1', 1, null),
            new ScheduledEvent('b', [], 's2', 2, null),
            new ScheduledEvent('c', [], 's3', 3, null),
        ];

        $body = $this->handler($events, 10)->handle(['after' => null, 'limit' => 2]);

        self::assertIsArray($body);
        self::assertSame($events[1]->key(), $body['next']);
        self::assertIsArray($body['items']);
        self::assertCount(2, $body['items']);
    }

    public function testAPageThatEndsExactlyAtTheLastRowHasNoNextPage(): void
    {
        $events = [new ScheduledEvent('a', [], 's1', 1, null), new ScheduledEvent('b', [], 's2', 2, null)];

        $body = $this->handler($events, 10)->handle(['after' => null, 'limit' => 2]);

        self::assertIsArray($body);
        self::assertNull($body['next']);
    }

    public function testAfterSkipsEverythingUpToAndIncludingThatKey(): void
    {
        $events = [
            new ScheduledEvent('a', [], 's1', 1, null),
            new ScheduledEvent('b', [], 's2', 2, null),
            new ScheduledEvent('c', [], 's3', 3, null),
        ];

        $body = $this->handler($events, 10)->handle(['after' => $events[0]->key(), 'limit' => 10]);

        self::assertIsArray($body);
        self::assertIsArray($body['items']);
        self::assertSame(['b', 'c'], array_column($body['items'], 'hook'));
    }

    public function testNothingScheduledIsAnEmptyPage(): void
    {
        self::assertSame(
            ['items' => [], 'next' => null],
            $this->handler([], 10)->handle(['after' => null, 'limit' => 5]),
        );
    }

    public function testWalkingEveryPageReturnsEachEventOnceEvenWhenEventsShareATimeAndAHook(): void
    {
        // Five events at one time on one hook differ only by their arguments' signature, so
        // a key built from time and hook alone would lose rows at every page boundary.
        $events = [];

        foreach (['e', 'c', 'a', 'd', 'b'] as $signature) {
            $events[] = new ScheduledEvent('same_hook', [$signature], $signature, 777, null);
        }

        $events[] = new ScheduledEvent('other', [], 'z', 100, null);
        $paged = new PagedExecution(new HandlerStage($this->handler($events, 1000)), new TestSigner());
        $contract = self::contract();
        $seen = [];
        $cursor = null;
        $pages = 0;

        do {
            $input = $cursor === null ? [] : ['cursor' => $cursor];
            $body = $paged->process(new PipelineContext($contract, $input, 'r'))->body;
            self::assertIsArray($body);

            foreach (self::items($body) as $item) {
                $seen[] = (string) json_encode([$item['hook'], $item['args']]);
            }

            $cursor = $body['next'];
            ++$pages;
        } while ($cursor !== null);

        self::assertSame(3, $pages);
        self::assertCount(6, array_unique($seen));
        self::assertSame('["other",[]]', $seen[0]);
    }

    public function testInputWithoutTheLimitPagingAddsIsAFaultNotARefusal(): void
    {
        $this->expectException(ProblemException::class);

        try {
            $this->handler([], 1)->handle([]);
        } catch (ProblemException $fault) {
            self::assertSame('joos.internal', $fault->problemCode());
            throw $fault;
        }
    }

    public function testAnAfterThatIsNotAKeyIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        $this->handler([], 1)->handle(['after' => 5, 'limit' => 1]);
    }

    public function testInputThatIsNotAMapIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        $this->handler([], 1)->handle('nope');
    }

    public function testTheContractDeclaresPagingForTheListAndNotForTheRead(): void
    {
        $contracts = ScheduleCapabilities::contracts();

        self::assertSame('schedule.list@v1', $contracts[0]->key->toString());
        self::assertEquals(new Pagination(defaultSize: 50, maximumSize: 200), $contracts[0]->pagination);
        self::assertSame('schedule.get@v1', $contracts[1]->key->toString());
        self::assertNull($contracts[1]->pagination);
    }

    /**
     * @param list<ScheduledEvent> $events
     */
    private function handler(array $events, int $now): ScheduleListHandler
    {
        return new ScheduleListHandler(new FixedEvents($events), new FixedClock($now));
    }

    /**
     * The rows of a page, each checked to be a map.
     *
     * @return list<array<string, mixed>>
     */
    private static function items(mixed $body): array
    {
        self::assertIsArray($body);
        $items = $body['items'] ?? null;
        self::assertIsArray($items);
        $rows = [];

        foreach ($items as $row) {
            self::assertIsArray($row);
            $named = [];

            foreach ($row as $name => $value) {
                $named[(string) $name] = $value;
            }

            $rows[] = $named;
        }

        return $rows;
    }

    private static function contract(): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString('schedule.list@v1'),
            new CapabilityHandlerReference(ScheduleListHandler::class),
            new SchemaReference('schemas/schedule/list-input.json'),
            new SchemaReference('schemas/schedule/list-output.json'),
            new PolicyRequirement('manage_options'),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(true, true), true),
            pagination: new Pagination(defaultSize: 2, maximumSize: 2),
        );
    }
}
