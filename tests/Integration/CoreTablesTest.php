<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Activates Core twice on the disposable WordPress, each time in a fresh PHP
 * process, and compares the schema and the migration log between the runs.
 */
final class CoreTablesTest extends TestCase
{
    private const HELPERS = <<<'PHP'
        const JOOS_TABLES = [
            'joos_jobs', 'joos_audit', 'joos_tokens', 'joos_idempotency', 'joos_schema_versions', 'joos_module_state',
        ];

        function joos_autoload(): void
        {
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
        }

        function joos_create(string $table): string
        {
            global $wpdb;
            $row = $wpdb->get_row($wpdb->prepare('SHOW CREATE TABLE %i', $table), ARRAY_N);

            return (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) ($row[1] ?? ''));
        }

        function joos_state(): array
        {
            global $wpdb;
            $prefix = $wpdb->get_blog_prefix();
            $state = ['tables' => [], 'log' => [], 'foreignKeys' => 0, 'claimIndex' => [], 'jobColumns' => []];

            foreach (JOOS_TABLES as $name) {
                $table = $prefix . $name;
                $info = $wpdb->get_row($wpdb->prepare(
                    'SELECT COUNT(*) AS found, MAX(TABLE_COLLATION) AS collation, MAX(ENGINE) AS engine'
                    . ' FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
                    $table
                ), ARRAY_A);
                $found = (int) $info['found'];
                $state['tables'][$name] = [
                    'found' => $found,
                    'collation' => $info['collation'],
                    'engine' => $info['engine'],
                    'create' => $found === 1 ? joos_create($table) : '',
                ];
            }

            if ($state['tables']['joos_schema_versions']['found'] === 1) {
                $state['log'] = $wpdb->get_results($wpdb->prepare(
                    'SELECT owner, migration, applied_at FROM %i ORDER BY id',
                    $prefix . 'joos_schema_versions'
                ), ARRAY_A);
            }

            $state['foreignKeys'] = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS'
                . ' WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s',
                $wpdb->esc_like($prefix . 'joos_') . '%'
            ));
            $state['claimIndex'] = $wpdb->get_col($wpdb->prepare(
                'SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()'
                . ' AND TABLE_NAME = %s AND INDEX_NAME = %s ORDER BY SEQ_IN_INDEX',
                $prefix . 'joos_jobs',
                'claim'
            ));
            $state['jobColumns'] = $wpdb->get_col($wpdb->prepare(
                'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
                . ' AND TABLE_NAME = %s ORDER BY ORDINAL_POSITION',
                $prefix . 'joos_jobs'
            ));
            $state['siteCollation'] = $wpdb->get_var($wpdb->prepare(
                'SELECT TABLE_COLLATION FROM information_schema.TABLES'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
                $prefix . 'options'
            ));

            return $state;
        }

        function joos_wordpress_schema(): array
        {
            global $wpdb;
            $prefix = $wpdb->get_blog_prefix();
            $schema = [];

            foreach ($wpdb->get_col('SHOW TABLES') as $table) {
                if (!str_starts_with($table, $prefix . 'joos_')) {
                    $schema[$table] = joos_create($table);
                }
            }

            return $schema;
        }
        PHP;

    /** @var array<string, mixed> */
    private static array $beforeActivation = [];

    /** @var array<string, mixed> */
    private static array $afterFirst = [];

    /** @var array<string, mixed> */
    private static array $afterSecond = [];

    /** @var array<string, mixed> */
    private static array $pending = [];

    /** @var array<string, mixed> */
    private static array $wordpress = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();

        // A clean slate: Core inactive and its own tables absent, nothing else touched.
        self::$beforeActivation = Site::evaluate(
            self::HELPERS . <<<'PHP'

            global $wpdb;
            deactivate_plugins(JOOS_PLUGIN);
            foreach (JOOS_TABLES as $name) {
                $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->get_blog_prefix() . $name));
            }
            joos_autoload();
            joos_result([
                'state' => joos_state(),
                'wordpress' => joos_wordpress_schema(),
                'pending' => \JOOservices\Core\Adapter\WordPress\Activation::pendingMigrations(),
                'tablesAfterReport' => joos_state()['tables']['joos_jobs']['found'],
            ]);
            PHP,
        );

        $activate = self::HELPERS . <<<'PHP'

            $activated = activate_plugin(JOOS_PLUGIN);
            if (is_wp_error($activated)) {
                fwrite(STDERR, $activated->get_error_message() . PHP_EOL);
                exit(1);
            }
            joos_result(['active' => is_plugin_active(JOOS_PLUGIN), 'state' => joos_state()]);
            PHP;

        self::$afterFirst = Site::evaluate($activate);

        // Deactivate and activate again in a new process: a re-activation.
        Site::evaluate('deactivate_plugins(JOOS_PLUGIN); joos_result([]);');
        self::$afterSecond = Site::evaluate($activate);

        self::$wordpress = Site::evaluate(self::HELPERS . "\njoos_result(['wordpress' => joos_wordpress_schema()]);");

        // A migration that is not applied is reported, and reporting applies nothing.
        self::$pending = Site::evaluate(
            self::HELPERS . <<<'PHP'

            global $wpdb;
            joos_autoload();
            $database = new \JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase($wpdb);
            $runner = new \JOOservices\Core\Persistence\Migration\MigrationRunner(
                $database,
                new \JOOservices\Core\Persistence\Migration\SchemaVersionStore($database)
            );
            $future = new class implements \JOOservices\Core\Persistence\Migration\Migration {
                public function id(): string
                {
                    return '9999999999_future';
                }

                public function up(\JOOservices\Core\Persistence\Database $database): void
                {
                    throw new \RuntimeException('A report must never run a migration.');
                }
            };
            $migrations = array_merge(\JOOservices\Core\Persistence\Migration\CoreMigrations::all(), [$future]);
            joos_result([
                'pending' => $runner->pending('core', $migrations),
                'core' => \JOOservices\Core\Adapter\WordPress\Activation::pendingMigrations(),
                'state' => joos_state(),
            ]);
            PHP,
        );
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testActivationCreatesEachOfTheSixTablesExactlyOnce(): void
    {
        $expected = [
            'joos_jobs', 'joos_audit', 'joos_tokens', 'joos_idempotency', 'joos_schema_versions', 'joos_module_state',
        ];

        foreach ([self::$afterFirst, self::$afterSecond] as $run) {
            self::assertTrue($run['active']);
            self::assertSame($expected, array_keys(self::tables($run)));

            foreach (self::tables($run) as $name => $table) {
                self::assertSame(1, $table['found'], $name);
                self::assertSame('InnoDB', $table['engine'], $name);
            }
        }
    }

    public function testTheTablesDidNotExistBeforeTheFirstActivation(): void
    {
        foreach (self::tables(self::state(self::$beforeActivation)) as $name => $table) {
            self::assertSame(0, $table['found'], $name);
        }
    }

    public function testReactivationChangesNeitherTheSchemaNorTheMigrationLog(): void
    {
        self::assertSame(self::tables(self::$afterFirst), self::tables(self::$afterSecond));
        self::assertSame(self::state(self::$afterFirst)['log'], self::state(self::$afterSecond)['log']);
    }

    public function testTheMigrationLogRecordsEachMigrationOnce(): void
    {
        $log = self::state(self::$afterSecond)['log'];

        self::assertIsArray($log);
        self::assertCount(2, $log);
        self::assertSame(['core', 'core'], array_column($log, 'owner'));
        self::assertSame(
            ['2026120401_create_core_tables', '2026120801_module_state_message'],
            array_column($log, 'migration'),
        );
    }

    public function testTablesUseTheSitesCharsetAndCollation(): void
    {
        $state = self::state(self::$afterFirst);

        self::assertIsString($state['siteCollation']);

        foreach (self::tables(self::$afterFirst) as $name => $table) {
            self::assertSame($state['siteCollation'], $table['collation'], $name);
        }
    }

    public function testNoForeignKeyIsDeclared(): void
    {
        self::assertSame(0, self::state(self::$afterSecond)['foreignKeys']);

        foreach (self::tables(self::$afterSecond) as $table) {
            self::assertIsString($table['create']);
            self::assertStringNotContainsStringIgnoringCase('FOREIGN KEY', $table['create']);
        }
    }

    public function testNoWordPressTableWasAltered(): void
    {
        $before = self::$beforeActivation['wordpress'];

        self::assertIsArray($before);
        self::assertNotSame([], $before);
        self::assertSame($before, self::$wordpress['wordpress']);
    }

    public function testTheJobsTableCarriesTheClaimIndexAndTheClaimColumns(): void
    {
        $state = self::state(self::$afterSecond);

        self::assertSame(['status', 'run_after', 'lease_until'], $state['claimIndex']);
        self::assertSame(
            [
                'id', 'kind', 'payload', 'status', 'attempts', 'run_after', 'lease_owner',
                'lease_until', 'idempotency_key', 'last_error', 'created_at', 'updated_at',
            ],
            $state['jobColumns'],
        );
    }

    public function testAPendingMigrationIsReportedAndNeverRunByTheReport(): void
    {
        self::assertSame(['9999999999_future'], self::$pending['pending']);
        self::assertSame([], self::$pending['core']);
        self::assertSame(self::state(self::$afterSecond)['log'], self::state(self::$pending)['log']);
        self::assertSame(self::tables(self::$afterSecond), self::tables(self::state(self::$pending)));
    }

    public function testReportingBeforeActivationCreatesNothing(): void
    {
        self::assertSame(
            ['2026120401_create_core_tables', '2026120801_module_state_message'],
            self::$beforeActivation['pending'],
        );
        self::assertSame(0, self::$beforeActivation['tablesAfterReport']);
    }

    /**
     * @param array<string, mixed> $run
     * @return array<string, mixed>
     */
    private static function state(array $run): array
    {
        $state = $run['state'] ?? $run;

        /** @var array<string, mixed> $state */
        return $state;
    }

    /**
     * @param array<string, mixed> $run
     * @return array<string, array<string, mixed>>
     */
    private static function tables(array $run): array
    {
        $tables = self::state($run)['tables'];

        /** @var array<string, array<string, mixed>> $tables */
        return $tables;
    }
}
