<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Status;

use JOOservices\Core\Cli\CommandLine;
use JOOservices\Core\Cli\DoctorCommand;
use JOOservices\Core\Kernel\Compat\VersionGuard;
use JOOservices\Core\Persistence\Migration\MigrationRegistry;
use JOOservices\Core\Persistence\Migration\MigrationRunner;
use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
use JOOservices\Core\Persistence\Migration\PendingMigrationReporter;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use JOOservices\Core\Status\ContainerState;
use JOOservices\Core\Status\StatusCapabilities;
use JOOservices\Core\Status\StatusGetHandler;
use JOOservices\Core\Status\StatusReader;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use JOOservices\Core\Tests\Unit\Persistence\Migration\FakeDatabase;
use JOOservices\Core\Tests\Unit\Persistence\Migration\RecordingMigration;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * status.get@v1 composes what already exists and measures nothing of its own.
 *
 * The parts are handed in, so these tests hold the composition: which facts the answer
 * carries, what it says when a migration is outstanding, and that the doctor command
 * reads the same reader rather than asking the schema a second time.
 */
final class StatusReaderTest extends TestCase
{
    public function testAC1ItAnswersTheVersionsTheSchemaTheContainerAndTheModules(): void
    {
        $answer = $this->reader()->read();

        self::assertSame(['version' => '0.1.0'], $answer['core']);
        self::assertSame(
            ['version' => '8.3.0', 'minimum' => VersionGuard::MINIMUM_PHP, 'supported' => true],
            $answer['php'],
        );
        self::assertSame(
            ['version' => '7.1.5', 'minimum' => VersionGuard::MINIMUM_WORDPRESS, 'supported' => true],
            $answer['wordpress'],
        );
        self::assertSame(['up_to_date' => true, 'pending' => []], $answer['schema']);
        self::assertSame(['compiled' => true], $answer['container']);
        $modules = self::member($answer, 'modules');
        self::assertSame(2, $modules['total'] ?? null);
        // A map of counts, and an object even when it holds nothing: a JSON array
        // there would not be what the output schema describes.
        self::assertInstanceOf(stdClass::class, $modules['states'] ?? null);
        self::assertSame(['active' => 1, 'failed' => 1], (array) $modules['states']);
    }

    public function testAC1ARuntimeBelowAFloorIsAnsweredAsUnsupportedRatherThanHidden(): void
    {
        $answer = $this->reader(php: '8.2.0', phpId: 80200, wordpress: '6.8')->read();

        self::assertFalse(self::member($answer, 'php')['supported'] ?? null);
        self::assertFalse(self::member($answer, 'wordpress')['supported'] ?? null);
        self::assertSame('8.2.0', self::member($answer, 'php')['version'] ?? null);
    }

    public function testAC1AWordPressVersionThatCannotBeReadIsAnsweredAsNothing(): void
    {
        $answer = $this->reader(wordpress: null)->read();

        $wordpress = self::member($answer, 'wordpress');
        self::assertArrayHasKey('version', $wordpress);
        self::assertNull($wordpress['version']);
        self::assertFalse($wordpress['supported'] ?? null);
    }

    public function testAC3AnOutstandingMigrationIsNamedWithItsOwner(): void
    {
        $registry = new MigrationRegistry();
        $registry->register('core', [new RecordingMigration('0001_schema'), new RecordingMigration('0002_tokens')]);
        $reader = $this->reader(registry: $registry);

        $answer = $reader->read();

        $schema = self::member($answer, 'schema');
        self::assertFalse($schema['up_to_date'] ?? null);
        self::assertSame([['owner' => 'core', 'ids' => ['0001_schema', '0002_tokens']]], $schema['pending'] ?? null);
    }

    public function testAnOwnerThatHasAppliedEverythingItDeclaresIsNotListedAsPending(): void
    {
        // The schema is up to date and the owner is registered: it must not appear in
        // the pending list, and up_to_date must still be true.
        $schema = new FakeDatabase();
        $schema->tables['wp_joos_schema_versions'] = true;
        $store = new SchemaVersionStore($schema);
        $applied = new RecordingMigration('0001_schema');
        $store->record('core', $applied->id());
        $registry = new MigrationRegistry();
        $registry->register('core', [$applied]);
        $modules = new ScriptedDatabase();
        $reader = StatusReaderFactory::of(new MigrationRunner($schema, $store), $registry, $modules);

        $answer = $reader->read();
        $state = self::member($answer, 'schema');

        self::assertTrue($state['up_to_date'] ?? null);
        self::assertSame([], $state['pending'] ?? null);
    }

    public function testAC2TheDoctorCommandReadsTheSameReader(): void
    {
        // One reader, two surfaces: the command cannot report a schema state the
        // capability would contradict, because it does not read the schema itself.
        $registry = new MigrationRegistry();
        $registry->register('core', [new RecordingMigration('0001_schema')]);
        $reader = $this->reader(registry: $registry);

        $report = (new DoctorCommand($reader))->execute();
        $answer = $reader->read();

        self::assertTrue($report->report()->hasPending());
        self::assertFalse(self::member($answer, 'schema')['up_to_date'] ?? null);
        $text = implode("\n", array_map(static fn (CommandLine $line): string => $line->text(), $report->lines()));
        self::assertStringContainsString('0001_schema', $text);
    }

    public function testTheRuntimeFallbackIsReportedAsSuchRatherThanAsCompiled(): void
    {
        $answer = $this->reader(compiled: false)->read();

        self::assertSame(['compiled' => false], $answer['container']);
    }

    public function testAModuleStateTheLifecycleNeverWroteIsCountedAsUnknown(): void
    {
        $answer = $this->reader(modules: [['module' => 'orders', 'state' => null], ['module' => 'billing']])->read();

        $modules = self::member($answer, 'modules');
        self::assertSame(2, $modules['total'] ?? null);
        self::assertSame(['unknown' => 2], (array) $modules['states']);
    }

    public function testTheHandlerAnswersTheReadersDocumentAndTakesNoInput(): void
    {
        $reader = $this->reader();
        $handler = new StatusGetHandler($reader);
        $document = json_encode($reader->read());

        self::assertSame($document, json_encode($handler->handle(null)));
        self::assertSame($document, json_encode($handler->handle(['anything' => true])));
    }

    public function testAC4TheContractIsAReadExposedEverywhereAndNeedsManageOptions(): void
    {
        $contracts = StatusCapabilities::contracts();

        self::assertCount(1, $contracts);
        $contract = $contracts[0];

        self::assertSame('status.get@v1', $contract->key->toString());
        self::assertSame('manage_options', $contract->requiredPolicy->name);
        self::assertTrue($contract->exposure->rest);
        self::assertTrue($contract->exposure->wpCli);
        self::assertTrue($contract->exposure->abilities->enabled);
        self::assertNull($contract->pagination);
    }


    /**
     * One member of the answer, read as the map the schema says it is.
     *
     * @param array<string, mixed> $answer
     * @return array<string, mixed>
     */
    private static function member(array $answer, string $name): array
    {
        $member = $answer[$name] ?? null;
        self::assertIsArray($member);

        /** @var array<string, mixed> $member */
        return $member;
    }

    /**
     * @param list<array<string, mixed>> $modules
     */
    private function reader(
        string $php = '8.3.0',
        int $phpId = 80300,
        ?string $wordpress = '7.1.5',
        bool $compiled = true,
        ?MigrationRegistry $registry = null,
        ?array $modules = null,
    ): StatusReader {
        $database = new ScriptedDatabase();
        /** @var list<array<string, string|null>> $rows */
        $rows = $modules ?? [
            ['module' => 'orders', 'state' => 'active', 'version' => '1.0.0'],
            ['module' => 'billing', 'state' => 'failed', 'version' => '0.9.0'],
        ];
        $database->queuedRows = $rows;

        return new StatusReader(
            '0.1.0',
            new VersionGuard($phpId, $php, $wordpress),
            new PendingMigrationReporter(
                new MigrationRunner($database, new SchemaVersionStore($database)),
                $registry ?? new MigrationRegistry(),
            ),
            new ModuleStateRepository($database, new ArrayCache()),
            new class ($compiled) implements ContainerState {
                public function __construct(private readonly bool $compiled)
                {
                }

                public function isCompiled(): bool
                {
                    return $this->compiled;
                }
            },
        );
    }
}
