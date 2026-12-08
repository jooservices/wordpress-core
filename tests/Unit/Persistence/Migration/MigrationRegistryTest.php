<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Migration;

use InvalidArgumentException;
use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Persistence\Migration\Migration;
use JOOservices\Core\Persistence\Migration\MigrationRegistry;
use PHPUnit\Framework\TestCase;

final class MigrationRegistryTest extends TestCase
{
    public function testCreateRegistersCoreAndAModuleCanRegisterBesideIt(): void
    {
        $registry = MigrationRegistry::create();
        $registry->register('portfolio', [new RecordingMigration('001_portfolio')]);

        self::assertSame(['core', 'portfolio'], $registry->owners());
        self::assertSame(
            ['2026120401_create_core_tables', '2026120801_module_state_message'],
            array_map(static fn (Migration $migration): string => $migration->id(), $registry->migrations('core')),
        );
        self::assertSame(
            ['001_portfolio'],
            array_map(static fn (Migration $migration): string => $migration->id(), $registry->migrations('portfolio')),
        );
    }

    public function testAnOwnerMayRegisterNoMigrations(): void
    {
        $registry = new MigrationRegistry();
        $registry->register('portfolio', []);

        self::assertSame(['portfolio'], $registry->owners());
        self::assertSame([], $registry->migrations('portfolio'));
    }

    public function testAnEmptyOwnerKeyIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('An owner key is required.');

        (new MigrationRegistry())->register('', [new RecordingMigration('001_first')]);
    }

    public function testRegisteringAnOwnerTwiceIsRefused(): void
    {
        $registry = new MigrationRegistry();
        CoreMigrations::register($registry);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Owner already registered: core');

        CoreMigrations::register($registry);
    }

    public function testAnUnknownOwnerIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Owner is not registered: portfolio');

        (new MigrationRegistry())->migrations('portfolio');
    }
}
