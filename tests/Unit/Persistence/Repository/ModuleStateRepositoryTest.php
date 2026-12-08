<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Repository;

use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use PHPUnit\Framework\TestCase;

final class ModuleStateRepositoryTest extends TestCase
{
    private ScriptedDatabase $database;

    private ArrayCache $cache;

    private ModuleStateRepository $states;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->cache = new ArrayCache();
        $this->states = new ModuleStateRepository($this->database, $this->cache);
    }

    public function testSaveWritesTheStateAndDropsTheCachedEntry(): void
    {
        $this->cache->set('joos_module_state', 'orders', ['state' => 'installed']);

        $this->states->save('orders', 'active', '1.2.0');

        self::assertSame(
            ['wp_joos_module_state', 'orders', 'active', '1.2.0', ''],
            $this->database->statements[0][1],
        );
        self::assertNull($this->cache->get('joos_module_state', 'orders'));
    }

    public function testSaveStoresTheFailureMessageAndTheTimeOnTheRow(): void
    {
        $this->states->save('orders', 'failed', '1.2.0', 'broken module exploded');

        self::assertSame(
            ['wp_joos_module_state', 'orders', 'failed', '1.2.0', 'broken module exploded'],
            $this->database->statements[0][1],
        );
        self::assertStringContainsString('UTC_TIMESTAMP()', $this->database->statements[0][0]);
        self::assertStringContainsString('message', $this->database->statements[0][0]);
    }

    public function testFindReadsTheDatabaseOnceThenTheCache(): void
    {
        /** @var array<string, string|null> $row */
        $row = ['module' => 'orders', 'state' => 'active'];
        $this->database->queuedRows = [$row];

        self::assertSame([$row, $row], [$this->states->find('orders'), $this->states->find('orders')]);
        self::assertCount(1, $this->database->statements);
    }

    public function testAnUnknownModuleIsNotCached(): void
    {
        self::assertNull($this->states->find('ghost'));
        self::assertSame([], $this->cache->entries);
    }

    public function testAllAlwaysReadsTheTable(): void
    {
        $this->database->queuedRows = [['module' => 'a'], ['module' => 'b']];

        self::assertSame($this->database->queuedRows, $this->states->all());
        self::assertSame(['wp_joos_module_state'], $this->database->statements[0][1]);
    }

    public function testRemoveDeletesTheRowAndTheCachedEntry(): void
    {
        $this->cache->set('joos_module_state', 'orders', ['state' => 'active']);

        $this->states->remove('orders');

        self::assertSame(['wp_joos_module_state', 'orders'], $this->database->statements[0][1]);
        self::assertNull($this->cache->get('joos_module_state', 'orders'));
    }
}
