<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Modules;

use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Modules\ModuleCapabilities;
use JOOservices\Core\Modules\ModuleListHandler;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use PHPUnit\Framework\TestCase;

/**
 * module.list@v1 answers what the lifecycle recorded, and nothing of its own.
 *
 * The rows come from a scripted database rather than from a site, because what these
 * tests hold is the reading: the state, the version and the reason a failure wrote.
 */
final class ModuleListHandlerTest extends TestCase
{
    public function testAC1ItAnswersEveryModuleWithItsStateVersionAndMessage(): void
    {
        $answer = $this->handler([
            ['module' => 'orders', 'state' => 'active', 'version' => '1.2.0', 'message' => null,
                'updated_at' => '2026-12-09 10:00:00'],
            ['module' => 'billing', 'state' => 'failed', 'version' => '0.9.0',
                'message' => 'Its manifest names a Core range this site is outside of.',
                'updated_at' => '2026-12-09 11:00:00'],
        ])->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        // In module order, whatever order the rows arrived in: the order is this
        // handler's and not the database collation's, because the cursor walks it.
        self::assertSame([
            PagedExecution::ITEMS => [
                [
                    'module' => 'billing',
                    'state' => 'failed',
                    'version' => '0.9.0',
                    'message' => 'Its manifest names a Core range this site is outside of.',
                    'updated_at' => '2026-12-09 11:00:00',
                ],
                [
                    'module' => 'orders',
                    'state' => 'active',
                    'version' => '1.2.0',
                    'message' => null,
                    'updated_at' => '2026-12-09 10:00:00',
                ],
            ],
            PagedExecution::NEXT => null,
        ], $answer);
    }

    public function testAC2AFailedModuleCarriesTheReasonTheLifecycleWrote(): void
    {
        $answer = $this->handler([
            ['module' => 'billing', 'state' => 'failed', 'version' => '0.9.0', 'message' => 'It threw on boot.',
                'updated_at' => '2026-12-09 11:00:00'],
        ])->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $first = $items[0] ?? null;
        self::assertIsArray($first);
        self::assertSame('It threw on boot.', $first['message'] ?? null);
    }

    public function testAC4APageStopsAtItsLimitAndNamesWhereTheNextOneStarts(): void
    {
        $rows = [
            ['module' => 'alpha', 'state' => 'active', 'version' => '1.0.0', 'message' => null, 'updated_at' => null],
            ['module' => 'beta', 'state' => 'active', 'version' => '1.0.0', 'message' => null, 'updated_at' => null],
            ['module' => 'gamma', 'state' => 'active', 'version' => '1.0.0', 'message' => null, 'updated_at' => null],
        ];
        $first = $this->handler($rows)->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 2]);

        self::assertIsArray($first);
        self::assertSame('beta', $first[PagedExecution::NEXT] ?? null);

        $second = $this->handler($rows)->handle([PagedExecution::AFTER => 'beta', PagedExecution::LIMIT => 2]);

        self::assertIsArray($second);
        $items = $second[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        self::assertSame(['gamma'], array_column($items, 'module'));
        self::assertNull($second[PagedExecution::NEXT]);
    }

    public function testAnInstallationWithNoModuleAnswersAnEmptyPage(): void
    {
        $answer = $this->handler([])->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertSame([PagedExecution::ITEMS => [], PagedExecution::NEXT => null], $answer);
    }

    public function testARowTheSiteWroteWithoutItsColumnsIsStillListed(): void
    {
        // The lifecycle owns the row. A listing that refused one odd row would hide
        // every other module, which is the opposite of what the screen is for.
        $answer = $this->handler([['module' => 'orders', 'state' => null, 'version' => 7, 'message' => 5]])
            ->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertSame([
            PagedExecution::ITEMS => [[
                'module' => 'orders',
                'state' => '',
                'version' => '',
                'message' => null,
                'updated_at' => null,
            ]],
            PagedExecution::NEXT => null,
        ], $answer);
    }

    public function testARowWithNoModuleNameAtAllIsListedAsAnEmptyName(): void
    {
        $answer = $this->handler([['state' => 'active']])
            ->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertSame([
            PagedExecution::ITEMS => [[
                'module' => '',
                'state' => 'active',
                'version' => '',
                'message' => null,
                'updated_at' => null,
            ]],
            PagedExecution::NEXT => null,
        ], $answer);
    }

    public function testARowBeforeTheCursorIsLeftBehindRatherThanRepeated(): void
    {
        $answer = $this->handler([['state' => 'active']])
            ->handle([PagedExecution::AFTER => 'alpha', PagedExecution::LIMIT => 10]);

        // '' sorts before 'alpha', so the cursor leaves it behind rather than
        // answering the same row on every page.
        self::assertSame([PagedExecution::ITEMS => [], PagedExecution::NEXT => null], $answer);
    }

    public function testARowWithNoNameIsOrderedBesideTheNamedOnesRatherThanDroppedFromTheOrder(): void
    {
        // The comparator reads a missing name as the empty string, which is what the
        // cursor filter reads it as too: the row takes its place in the order instead of
        // landing wherever the sort happened to leave it.
        $rows = [
            ['module' => 'beta', 'state' => 'active', 'version' => '1.0.0', 'message' => null, 'updated_at' => null],
            ['state' => 'failed', 'version' => '1.0.0', 'message' => 'No manifest.', 'updated_at' => null],
            ['module' => 'alpha', 'state' => 'active', 'version' => '1.0.0', 'message' => null, 'updated_at' => null],
        ];

        $answer = $this->handler($rows)->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        self::assertSame(['', 'alpha', 'beta'], array_map(
            static function (mixed $item): string {
                self::assertIsArray($item);
                $module = $item['module'] ?? null;
                self::assertIsString($module);

                return $module;
            },
            $items,
        ));
    }

    public function testAPageIsWalkedByTheSameComparisonItIsOrderedBy(): void
    {
        // A database sorts by its collation: utf8mb4_unicode_ci puts a_b before a-b,
        // while a cursor compares byte by byte. With two names that differ only there,
        // a page built on one order and filtered by the other would skip one of them.
        $rows = [
            ['module' => 'joos_b', 'state' => 'active', 'version' => '1.0.0', 'message' => null, 'updated_at' => null],
            ['module' => 'joos-b', 'state' => 'active', 'version' => '1.0.0', 'message' => null, 'updated_at' => null],
        ];
        $seen = [];
        $after = null;

        for ($page = 0; $page < 4; ++$page) {
            $answer = $this->handler($rows)->handle([PagedExecution::AFTER => $after, PagedExecution::LIMIT => 1]);
            self::assertIsArray($answer);
            $items = $answer[PagedExecution::ITEMS] ?? null;
            self::assertIsArray($items);

            foreach ($items as $item) {
                self::assertIsArray($item);
                $module = $item['module'] ?? null;
                self::assertIsString($module);
                $seen[] = $module;
            }

            $after = $answer[PagedExecution::NEXT] ?? null;

            if ($after === null) {
                break;
            }

            self::assertIsString($after);
        }

        self::assertSame(['joos-b', 'joos_b'], $seen);
    }

    public function testADispatchWithoutThePagingLayerIsRefused(): void
    {
        // The paging layer puts after and limit on the input. Without them there is no
        // page that would be honest, so the handler refuses instead of guessing one.
        foreach (
            [
                'not an object' => 'not an object',
                'no after' => [PagedExecution::LIMIT => 10],
                'after of the wrong type' => [PagedExecution::AFTER => 7, PagedExecution::LIMIT => 10],
                'no limit' => [PagedExecution::AFTER => null],
                'limit of the wrong type' => [PagedExecution::AFTER => null, PagedExecution::LIMIT => '10'],
                'limit of zero' => [PagedExecution::AFTER => null, PagedExecution::LIMIT => 0],
            ] as $case => $input
        ) {
            try {
                $this->handler([])->handle($input);
                self::fail('A dispatch without the paging layer answered a page: ' . $case);
            } catch (ProblemException $refusal) {
                self::assertSame('joos.internal', $refusal->problemCode(), $case);
            }
        }
    }

    public function testAC3TheContractIsAReadExposedEverywhereAndNeedsThePluginsCapability(): void
    {
        $contracts = ModuleCapabilities::contracts();

        self::assertCount(1, $contracts);
        $contract = $contracts[0];

        self::assertSame('module.list@v1', $contract->key->toString());
        self::assertSame('activate_plugins', $contract->requiredPolicy->name);
        self::assertTrue($contract->exposure->rest);
        self::assertTrue($contract->exposure->wpCli);
        self::assertTrue($contract->exposure->abilities->enabled);
        self::assertNotNull($contract->pagination);
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function handler(array $rows): ModuleListHandler
    {
        $database = new ScriptedDatabase();
        /** @var list<array<string, string|null>> $rows */
        $database->queuedRows = $rows;

        return new ModuleListHandler(new ModuleStateRepository($database, new ArrayCache()));
    }
}
