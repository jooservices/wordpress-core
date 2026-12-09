<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Migration;

use JOOservices\Core\Persistence\Migration\MigrationRegistry;
use JOOservices\Core\Persistence\Migration\MigrationRunner;
use JOOservices\Core\Persistence\Migration\OwnerMigrations;
use JOOservices\Core\Persistence\Migration\PendingMigrationReporter;
use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PendingMigrationReporterTest extends TestCase
{
    public function testReportsEveryRegisteredOwnerAndRunsNothing(): void
    {
        $database = new FakeDatabase();
        $database->tables['wp_joos_schema_versions'] = true;
        $store = new SchemaVersionStore($database);
        $store->record('core', '001_applied');
        $pending = new RecordingMigration('002_pending');
        $portfolio = new RecordingMigration('003_portfolio');
        $registry = new MigrationRegistry();
        $registry->register('core', [new RecordingMigration('001_applied'), $pending]);
        $registry->register('portfolio', [$portfolio]);
        $reporter = new PendingMigrationReporter(new MigrationRunner($database, $store), $registry);

        $report = $reporter->report();

        self::assertSame(
            ['core' => ['002_pending'], 'portfolio' => ['003_portfolio']],
            self::pending($report->owners()),
        );
        self::assertTrue($report->hasPending());
        self::assertSame(
            'Migrations are outstanding. core: 002_pending. portfolio: 003_portfolio. Run wp joos core migrate.',
            $report->notice(),
        );
        self::assertSame(0, $pending->runs);
        self::assertSame(0, $portfolio->runs);
        self::assertSame([], $database->schemas);
        self::assertSame(['core' => ['001_applied']], $database->log);
    }

    public function testAnOwnerThatIsCurrentContributesNoNotice(): void
    {
        $database = new FakeDatabase();
        $database->tables['wp_joos_schema_versions'] = true;
        $store = new SchemaVersionStore($database);
        $store->record('core', '002_second');
        $store->record('core', '001_first');
        $registry = new MigrationRegistry();
        $registry->register('portfolio', []);
        $registry->register('core', [new RecordingMigration('002_second'), new RecordingMigration('001_first')]);
        $report = (new PendingMigrationReporter(new MigrationRunner($database, $store), $registry))->report();

        self::assertSame(['portfolio' => [], 'core' => []], self::pending($report->owners()));
        self::assertFalse($report->hasPending());
        self::assertSame('', $report->notice());
    }

    public function testNoticeSkipsOwnersThatHaveNothingOutstanding(): void
    {
        $database = new FakeDatabase();
        $database->tables['wp_joos_schema_versions'] = true;
        $store = new SchemaVersionStore($database);
        $store->record('portfolio', '001_done');
        $registry = new MigrationRegistry();
        $registry->register('core', [new RecordingMigration('009_later'), new RecordingMigration('002_next')]);
        $registry->register('portfolio', [new RecordingMigration('001_done')]);
        $report = (new PendingMigrationReporter(new MigrationRunner($database, $store), $registry))->report();

        self::assertSame(
            'Migrations are outstanding. core: 002_next, 009_later. Run wp joos core migrate.',
            $report->notice(),
        );
    }

    public function testAnEmptyRegistryHasNothingOutstanding(): void
    {
        $database = new FakeDatabase();
        $report = (new PendingMigrationReporter(
            new MigrationRunner($database, new SchemaVersionStore($database)),
            new MigrationRegistry(),
        ))->report();

        self::assertSame([], $report->owners());
        self::assertFalse($report->hasPending());
        self::assertSame('', $report->notice());
        self::assertSame([], $database->schemas);
    }

    public function testAC2BootingTheKernelLeavesAPendingMigrationUnapplied(): void
    {
        $decoded = $this->runFreshProcess($this->bootScript());

        self::assertFalse($decoded['bootedBefore']);
        self::assertTrue($decoded['bootedAfter']);
        self::assertSame(0, $decoded['runs']);
        self::assertSame($decoded['schemasBefore'], $decoded['schemasAfter']);
        self::assertSame([], $decoded['schemasAfter']);
        self::assertSame($decoded['logBefore'], $decoded['logAfter']);
        self::assertSame(['core' => ['001_applied'], 'portfolio' => ['001_portfolio']], $decoded['logAfter']);
        self::assertSame(['002_pending'], $decoded['pendingCore']);
        self::assertSame([], $decoded['pendingPortfolio']);
        self::assertSame(
            'Migrations are outstanding. core: 002_pending. Run wp joos core migrate.',
            $decoded['notice'],
        );
        self::assertSame(
            [
                ['warning', 'core: pending 002_pending.'],
                ['success', 'portfolio: up to date.'],
            ],
            $decoded['lines'],
        );
        $guest = $decoded['guest'];
        $admin = $decoded['admin'];

        self::assertIsString($guest);
        self::assertIsString($admin);
        self::assertSame('', $guest);
        self::assertStringContainsString('class="notice notice-warning"', $admin);
        self::assertStringContainsString('core: 002_pending', $admin);
        self::assertStringNotContainsString('<script>', $admin);
    }

    /**
     * @param list<OwnerMigrations> $owners
     * @return array<string, list<string>>
     */
    private static function pending(array $owners): array
    {
        $pending = [];

        foreach ($owners as $owner) {
            $pending[$owner->owner()] = $owner->ids();
        }

        return $pending;
    }

    private function bootScript(): string
    {
        $autoload = dirname(__DIR__, 4) . '/vendor/autoload.php';

        return "<?php\n\ndeclare(strict_types=1);\n\nrequire " . var_export($autoload, true) . ";\n\n" . <<<'PHP'
            use JOOservices\Core\Adapter\WordPress\Admin\PendingMigrationNotice;
            use JOOservices\Core\Cli\DoctorCommand;
            use JOOservices\Core\Tests\Unit\Status\StatusReaderFactory;
            use JOOservices\Core\Kernel\Kernel;
            use JOOservices\Core\Persistence\Database;
            use JOOservices\Core\Persistence\Migration\MigrationRegistry;
            use JOOservices\Core\Persistence\Migration\MigrationRunner;
            use JOOservices\Core\Persistence\Migration\PendingMigrationReporter;
            use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
            use JOOservices\Core\Persistence\Migration\Migration;
            use JOOservices\Core\Tests\Unit\Persistence\Migration\FakeDatabase;
            use JOOservices\Core\Tests\Unit\Persistence\Migration\RecordingMigration;

            function add_action(string $hook, callable $callback, int $priority = 10, int $accepted = 1): void
            {
                $GLOBALS['joos_actions'][] = [$hook, $callback, $priority, $accepted];
            }

            function current_user_can(string $capability, mixed ...$args): bool
            {
                return ($GLOBALS['joos_can'] ?? false) === true && $capability === 'manage_options';
            }

            $database = new FakeDatabase();
            $database->tables['wp_joos_schema_versions'] = true;
            $store = new SchemaVersionStore($database);
            $store->record('core', '001_applied');
            $store->record('portfolio', '001_portfolio');
            $pending = new class implements Migration {
                public int $runs = 0;

                public function id(): string
                {
                    return '002_pending';
                }

                public function up(Database $database): void
                {
                    $this->runs++;
                    $database->applySchema('CREATE TABLE wp_joos_pending (id int);');
                }
            };
            $registry = new MigrationRegistry();
            $registry->register('core', [new RecordingMigration('001_applied'), $pending]);
            $registry->register('portfolio', [new RecordingMigration('001_portfolio')]);
            $reporter = new PendingMigrationReporter(new MigrationRunner($database, $store), $registry);
            $schemasBefore = $database->schemas;
            $logBefore = $database->log;

            $bootedBefore = Kernel::booted();
            Kernel::boot();
            $report = $reporter->report();
            $lines = [];

            $doctor = new DoctorCommand(
                StatusReaderFactory::of(new MigrationRunner($database, $store), $registry, $database),
            );

            foreach ($doctor->execute()->lines() as $line) {
                $lines[] = [$line->level(), $line->text()];
            }

            $pendingCore = [];
            $pendingPortfolio = [];

            foreach ($report->owners() as $owner) {
                if ($owner->owner() === 'core') {
                    $pendingCore = $owner->ids();
                }

                if ($owner->owner() === 'portfolio') {
                    $pendingPortfolio = $owner->ids();
                }
            }

            $notice = new PendingMigrationNotice(static fn (): string => $report->notice());
            $notice->register();
            $callback = $GLOBALS['joos_actions'][0][1];
            $GLOBALS['joos_can'] = false;
            ob_start();
            $callback();
            $guest = ob_get_clean();
            $GLOBALS['joos_can'] = true;
            ob_start();
            $callback();
            $admin = ob_get_clean();

            echo json_encode([
                'bootedBefore' => $bootedBefore,
                'bootedAfter' => Kernel::booted(),
                'runs' => $pending->runs,
                'schemasBefore' => $schemasBefore,
                'schemasAfter' => $database->schemas,
                'logBefore' => $logBefore,
                'logAfter' => $database->log,
                'pendingCore' => $pendingCore,
                'pendingPortfolio' => $pendingPortfolio,
                'notice' => $report->notice(),
                'lines' => $lines,
                'guest' => $guest,
                'admin' => $admin,
            ]);
            PHP;
    }

    /**
     * @return array<string, mixed>
     */
    private function runFreshProcess(string $source): array
    {
        $path = tempnam(sys_get_temp_dir(), 'joos-boot-');

        if (!is_string($path)) {
            throw new RuntimeException('Could not create a temporary file.');
        }

        $script = $path . '.php';

        if (!rename($path, $script)) {
            throw new RuntimeException('Could not name the temporary script.');
        }

        file_put_contents($script, $source);

        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=1', $script],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );

        if (!is_resource($process)) {
            unlink($script);

            throw new RuntimeException('Could not start a process.');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        unlink($script);
        $stdout = is_string($stdout) ? $stdout : '';
        $stderr = is_string($stderr) ? $stderr : '';

        if ($exitCode !== 0) {
            throw new RuntimeException("The boot script failed (exit {$exitCode})\n{$stderr}{$stdout}");
        }

        $decoded = json_decode($stdout, true);

        if (!is_array($decoded)) {
            throw new RuntimeException("The boot script returned something that is not JSON.\n{$stderr}{$stdout}");
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
