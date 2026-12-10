<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Audit;

use JOOservices\Core\Audit\AuditCapabilities;
use JOOservices\Core\Audit\AuditListHandler;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Persistence\Repository\AuditRepository;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * audit.list@v1 answers the trail newest first, one page at a time.
 */
final class AuditListHandlerTest extends TestCase
{
    private ScriptedDatabase $database;

    private AuditListHandler $handler;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->handler = new AuditListHandler(new AuditRepository($this->database));
    }

    public function testAC1ARowIsAnsweredWithEveryMemberTheTrailRecorded(): void
    {
        $this->database->queuedRows = [$this->row(41, context: '{"key":"blogname"}')];

        $answer = $this->handler->handle($this->page());

        self::assertEquals([
            PagedExecution::ITEMS => [[
                'id' => 41,
                'actor' => 'user:7',
                'capability' => 'settings.set@v1',
                'result' => 'ok',
                'request_id' => 'req-41',
                'duration_ms' => 12,
                'context' => (object) ['key' => 'blogname'],
                'created_at' => '2026-12-10 09:00:00',
            ]],
            PagedExecution::NEXT => null,
        ], $answer);
    }

    public function testAnEmptyTrailAnswersAnEmptyPage(): void
    {
        $answer = $this->handler->handle($this->page());

        self::assertSame([PagedExecution::ITEMS => [], PagedExecution::NEXT => null], $answer);
    }

    public function testAC2OneRowMoreThanThePageProvesThereIsAnotherAndNamesWhereItStarts(): void
    {
        // The page asks for one row more than it returns. That row is never answered; it
        // only says the walk is not over, and the id of the last row answered is where
        // the next page starts.
        $this->database->queuedRows = [$this->row(30), $this->row(29), $this->row(28)];

        $answer = $this->handler->handle($this->page(limit: 2));

        self::assertIsArray($answer);
        self::assertSame([30, 29], $this->ids($answer));
        self::assertSame('29', $answer[PagedExecution::NEXT] ?? null);
        self::assertSame(3, $this->database->statements[0][1][9]);
    }

    public function testAC2TheLastPageSaysSoWithNullRatherThanWithTheIdItStoppedAt(): void
    {
        $this->database->queuedRows = [$this->row(2), $this->row(1)];

        $answer = $this->handler->handle($this->page(limit: 2));

        self::assertIsArray($answer);
        self::assertSame([2, 1], $this->ids($answer));
        self::assertNull($answer[PagedExecution::NEXT]);
    }

    public function testAC2ThePageStartsBelowTheRowTheCursorStoppedAt(): void
    {
        $this->handler->handle($this->page(after: '29'));

        self::assertSame(['wp_joos_audit', 29, 29, '', '', '', '', '', '', 21], $this->database->statements[0][1]);
    }

    public function testAC3EachFilterAndAllOfThemTogetherReachTheStatementAsValues(): void
    {
        $this->handler->handle($this->page(filters: [
            'request_id' => 'req-9',
            'actor' => 'user:7',
            'capability' => 'settings.set@v1',
        ]));

        self::assertSame(
            ['wp_joos_audit', 0, 0, 'user:7', 'user:7', 'settings.set@v1', 'settings.set@v1', 'req-9', 'req-9', 21],
            $this->database->statements[0][1],
        );
    }

    public function testAContextThatIsNotJsonIsAnsweredAsNothingRatherThanBreakingThePage(): void
    {
        // A row the site wrote some other way must not fail the whole listing: the other
        // rows on the page are what the operator came for.
        $this->database->queuedRows = [
            $this->row(3, context: '{not json'),
            $this->row(2, context: null),
            $this->row(1, context: '[]'),
        ];

        $answer = $this->handler->handle($this->page());

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $contexts = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            // The member is there to be read: ?? would hide the difference between null
            // and absent, and the answer schema requires it.
            self::assertArrayHasKey('context', $item);
            $contexts[] = $item['context'];
        }

        self::assertSame([null, null, []], $contexts);
    }

    public function testARowWithMissingColumnsIsStillListed(): void
    {
        $this->database->queuedRows = [['id' => '5']];

        $answer = $this->handler->handle($this->page());

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $first = $items[0] ?? null;
        self::assertIsArray($first);
        self::assertSame(5, $first['id'] ?? null);
        self::assertSame('', $first['actor'] ?? null);
        self::assertSame('', $first['result'] ?? null);
        self::assertSame(0, $first['duration_ms'] ?? null);
        self::assertArrayHasKey('context', $first);
        self::assertNull($first['context']);
    }

    /**
     * @return array<string, array{array<mixed>}>
     */
    public static function inputsThePagingLayerWouldNotGive(): array
    {
        return [
            'no members' => [[]],
            'no position' => [[PagedExecution::LIMIT => 10]],
            'a position that is not text' => [[PagedExecution::AFTER => 7, PagedExecution::LIMIT => 10]],
            'a position that is not a row id' => [[PagedExecution::AFTER => 'abc', PagedExecution::LIMIT => 10]],
            'a position of zero' => [[PagedExecution::AFTER => '0', PagedExecution::LIMIT => 10]],
            'no limit' => [[PagedExecution::AFTER => null]],
            'a limit that is not a number' => [[PagedExecution::AFTER => null, PagedExecution::LIMIT => '10']],
            'a limit below one' => [[PagedExecution::AFTER => null, PagedExecution::LIMIT => 0]],
            'a filter that is empty' => [[PagedExecution::AFTER => null, PagedExecution::LIMIT => 10, 'actor' => '']],
            'a filter that is not text' => [
                [PagedExecution::AFTER => null, PagedExecution::LIMIT => 10, 'capability' => 7],
            ],
        ];
    }

    /**
     * @param array<mixed> $input
     */
    #[DataProvider('inputsThePagingLayerWouldNotGive')]
    public function testADispatchWithoutThePagingLayerOrWithAFilterItCannotReadIsRefused(array $input): void
    {
        // Dropping a filter would widen the answer without saying so, and guessing a
        // position would skip or repeat rows. Refusing is the only honest answer.
        try {
            $this->handler->handle($input);
            self::fail('The input was accepted.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.internal', $refusal->problemCode());
        }

        self::assertSame([], $this->database->statements);
    }

    public function testAnInputThatIsNotNamedMembersAtAllIsRefused(): void
    {
        $this->expectException(ProblemException::class);
        $this->handler->handle('not an object');
    }

    public function testAC4TheContractIsAPrivilegedPureReadExposedEverywhere(): void
    {
        $contracts = AuditCapabilities::contracts();
        self::assertCount(1, $contracts);
        $list = $contracts[0];

        self::assertSame('audit.list@v1', $list->key->toString());
        self::assertSame(AuditListHandler::class, $list->handler->serviceId);
        self::assertSame('manage_options', $list->requiredPolicy->name);
        self::assertSame(SideEffectClass::PURE, $list->sideEffectClass);
        self::assertSame(TransactionMode::NONE, $list->transactionMode);
        self::assertSame(IdempotencyRule::IDEMPOTENT, $list->idempotencyRule);
        self::assertTrue($list->exposure->rest);
        self::assertTrue($list->exposure->abilities->enabled);
        self::assertTrue($list->exposure->abilities->showInRest);
        self::assertTrue($list->exposure->wpCli);
        self::assertNotNull($list->pagination);
    }

    /**
     * @param array<string, string> $filters
     * @return array<string, mixed>
     */
    private function page(?string $after = null, int $limit = 20, array $filters = []): array
    {
        return [...$filters, PagedExecution::AFTER => $after, PagedExecution::LIMIT => $limit];
    }

    /**
     * @return array<string, string|null>
     */
    private function row(int $id, ?string $context = null): array
    {
        return [
            'id' => (string) $id,
            'actor' => 'user:7',
            'capability' => 'settings.set@v1',
            'result' => 'ok',
            'request_id' => 'req-' . $id,
            'duration_ms' => '12',
            'context' => $context,
            'created_at' => '2026-12-10 09:00:00',
        ];
    }

    /**
     * @param array<mixed> $answer
     * @return list<int>
     */
    private function ids(array $answer): array
    {
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $ids = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            $id = $item['id'] ?? null;
            self::assertIsInt($id);
            $ids[] = $id;
        }

        return $ids;
    }
}
