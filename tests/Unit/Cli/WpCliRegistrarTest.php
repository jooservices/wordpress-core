<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cli;

use JOOservices\Core\Adapter\WordPress\Cli\WpCliRegistrar;
use JOOservices\Core\Cli\ContainerWarmResult;
use JOOservices\Core\Container\ContainerHash;
use JOOservices\Core\Container\DeclaredModules;
use JOOservices\Core\Module\ActiveModuleSet;
use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Tests\Unit\Fixtures\DbDeltaRecorder;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use wpdb;

final class WpCliRegistrarTest extends TestCase
{
    private wpdb $wpdb;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once __DIR__ . '/../Fixtures/wpdb.php';

        if (!defined('ABSPATH')) {
            define('ABSPATH', dirname(__DIR__) . '/Fixtures/wordpress/');
        }
    }

    protected function setUp(): void
    {
        $this->wpdb = new wpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
        DbDeltaRecorder::$calls = [];
        WpCliProbe::reset();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb']);
        DbDeltaRecorder::$calls = [];
        WpCliProbe::reset();
        parent::tearDown();
    }

    public function testTheDoctorCommandReadsTheSchemaStateOnce(): void
    {
        // It used to report once for the value it returned and once more for the lines
        // it printed, so the two could disagree and every run cost two reads.
        // WP_CLI stays undefined: defining it would leak into the test that asserts the
        // commands are absent without it, because the class lives for the whole process.
        $this->wpdb->varResult = 'wp_joos_schema_versions';
        $this->wpdb->colResult = ['2026120401_create_core_tables', '2026120801_module_state_message'];

        $report = WpCliRegistrar::doctor();

        $reads = array_values(array_filter(
            $this->wpdb->queries,
            static fn (string $query): bool => str_contains($query, 'joos_schema_versions')
                && stripos($query, 'select') !== false,
        ));

        self::assertCount(1, $reads, implode("\n", $this->wpdb->queries));
        self::assertSame([], $report->owners()[0]->ids());
        self::assertSame([], DbDeltaRecorder::$calls);
    }

    public function testCommandsAreRegisteredOnlyWhenWpCliIsPresentAndReportWithoutImplicitMigration(): void
    {
        self::assertFalse(class_exists('WP_CLI', false));

        $absent = WpCliRegistrar::doctor();

        self::assertSame([CoreMigrations::OWNER], array_map(
            static fn ($owner): string => $owner->owner(),
            $absent->owners(),
        ));
        self::assertSame(
            ['2026120401_create_core_tables', '2026120801_module_state_message'],
            $absent->owners()[0]->ids(),
        );
        self::assertSame([], DbDeltaRecorder::$calls);
        WpCliRegistrar::register();
        self::assertSame([], WpCliProbe::$commands);

        $this->defineWpCli();
        WpCliRegistrar::register();
        $commands = $this->registeredCommands();

        self::assertSame(
            [
                'joos core migrate',
                'joos core doctor',
                'joos core retention:run',
                'joos core container:warm',
            ],
            array_keys($commands),
        );

        $this->command($commands, 'joos core doctor')();

        self::assertSame(
            [['warning', 'core: pending 2026120401_create_core_tables, 2026120801_module_state_message.']],
            WpCliProbe::$output,
        );
        self::assertSame([], DbDeltaRecorder::$calls);

        $this->wpdb->varResult = 'wp_joos_schema_versions';
        $this->wpdb->colResult = ['2026120401_create_core_tables', '2026120801_module_state_message'];
        WpCliProbe::reset();
        $this->command($commands, 'joos core doctor')();
        $this->command($commands, 'joos core migrate')();

        self::assertSame(
            [
                ['success', 'core: up to date.'],
                ['success', 'No migrations were pending.'],
            ],
            WpCliProbe::$output,
        );
        self::assertSame([], DbDeltaRecorder::$calls);

        $this->wpdb->varResult = null;
        $this->wpdb->colResult = [];
        WpCliProbe::reset();
        $this->command($commands, 'joos core migrate')();

        self::assertSame(
            [['success', 'Applied core: 2026120401_create_core_tables, 2026120801_module_state_message.']],
            WpCliProbe::$output,
        );
        self::assertCount(7, DbDeltaRecorder::$calls);
    }

    public function testTheRetentionCommandRunsOnceAndPrintsTheCountOfEachTable(): void
    {
        require_once __DIR__ . '/../Fixtures/options.php';
        $this->defineWpCli();
        WpCliRegistrar::register();
        $this->wpdb->queryResult = 2;

        $removed = WpCliRegistrar::retention();

        self::assertSame(['joos_jobs' => 2, 'joos_idempotency' => 2, 'joos_audit' => 2], $removed);
        self::assertSame(
            [
                ['success', 'joos_jobs: removed 2.'],
                ['success', 'joos_idempotency: removed 2.'],
                ['success', 'joos_audit: removed 2.'],
            ],
            array_slice(WpCliProbe::$output, -3),
        );
    }

    public function testContainerWarmCompilesTheManifestHashAndPrintsIt(): void
    {
        $this->defineWpCli();
        WpCliProbe::reset();
        ActiveModuleSet::forget();
        $root = dirname(__DIR__, 3);
        $build = $root . '/build';
        $saved = $this->snapshotContainers($build);

        try {
            WpCliRegistrar::register();
            $result = $this->command($this->registeredCommands(), 'joos core container:warm')();
            $modules = DeclaredModules::read($root . '/joos-modules.json');

            self::assertIsArray($modules);
            $hash = ContainerHash::compute($modules);
            self::assertSame('97a32976869db880', $hash);
            self::assertInstanceOf(ContainerWarmResult::class, $result);
            self::assertSame($hash, $result->hash());
            self::assertSame([['success', 'hash ' . $hash]], WpCliProbe::$output);
            self::assertFileExists($build . '/container-' . $hash . '.php');
        } finally {
            $this->restoreContainers($build, $saved);
            ActiveModuleSet::forget();
        }
    }

    /**
     * The stand-in records commands from a class defined at runtime, which this
     * process cannot see by reading the property as a constant.
     *
     * @return array<string, callable>
     */
    private function registeredCommands(): array
    {
        $recorded = (new \ReflectionClass(WpCliProbe::class))->getStaticPropertyValue('commands');

        if (!is_array($recorded) || $recorded === []) {
            throw new RuntimeException('WP-CLI did not register the commands.');
        }

        $commands = [];

        foreach ($recorded as $command) {
            if (!is_array($command)) {
                throw new RuntimeException('A recorded command is not a pair.');
            }

            $name = $command[0] ?? null;
            $callable = $command[1] ?? null;

            if (!is_string($name) || !is_callable($callable)) {
                throw new RuntimeException('A recorded command is not callable.');
            }

            $commands[$name] = $callable;
        }

        return $commands;
    }

    /**
     * @param array<string, callable> $commands
     */
    private function command(array $commands, string $name): callable
    {
        $command = $commands[$name] ?? null;

        if (!is_callable($command)) {
            throw new RuntimeException($name . ' was not registered.');
        }

        return $command;
    }

    /**
     * @return array<string, string> basename => contents, so the test can put the tree back
     */
    private function snapshotContainers(string $build): array
    {
        $saved = [];

        foreach (glob($build . '/container-*.php') ?: [] as $file) {
            if (!is_file($file)) {
                continue;
            }

            $contents = file_get_contents($file);

            if (is_string($contents)) {
                $saved[basename($file)] = $contents;
            }
        }

        return $saved;
    }

    /**
     * @param array<string, string> $saved
     */
    private function restoreContainers(string $build, array $saved): void
    {
        foreach (glob($build . '/container-*.php') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        if ($saved === []) {
            return;
        }

        if (!is_dir($build) && !mkdir($build, 0775, true) && !is_dir($build)) {
            throw new RuntimeException('Could not restore the build directory.');
        }

        foreach ($saved as $name => $contents) {
            file_put_contents($build . '/' . $name, $contents);
        }
    }

    private function defineWpCli(): void
    {
        if (class_exists('WP_CLI', false)) {
            return;
        }

        $path = tempnam(sys_get_temp_dir(), 'joos-wpcli-');

        if (!is_string($path)) {
            throw new RuntimeException('Could not create a temporary file.');
        }

        $script = $path . '.php';

        if (!rename($path, $script)) {
            throw new RuntimeException('Could not name the temporary WP-CLI file.');
        }

        file_put_contents(
            $script,
            <<<'PHP'
            <?php

            declare(strict_types=1);

            class WP_CLI
            {
                /**
                 * @param array<mixed> $args
                 */
                public static function add_command(string $name, callable $callable, array $args = []): void
                {
                    JOOservices\Core\Tests\Unit\Cli\WpCliProbe::addCommand($name, $callable);
                }

                public static function success(string $message): void
                {
                    JOOservices\Core\Tests\Unit\Cli\WpCliProbe::output('success', $message);
                }

                public static function warning(string $message): void
                {
                    JOOservices\Core\Tests\Unit\Cli\WpCliProbe::output('warning', $message);
                }
            }
            PHP,
        );

        try {
            require $script;
        } finally {
            unlink($script);
        }
    }
}
