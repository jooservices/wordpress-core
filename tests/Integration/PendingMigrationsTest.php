<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A real request on the disposable site must report an outstanding migration and
 * leave it unapplied. wp joos core migrate is the act that applies it.
 */
final class PendingMigrationsTest extends TestCase
{
    private const MU_PLUGIN = '/var/www/html/wp-content/mu-plugins/joos-schema-probe.php';

    private const AUTOLOAD = '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';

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
            $state = ['tables' => [], 'log' => []];

            foreach (JOOS_TABLES as $name) {
                $table = $prefix . $name;
                $foundName = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
                $found = is_string($foundName) && $foundName !== '' ? 1 : 0;
                $state['tables'][$name] = [
                    'found' => $found,
                    'create' => $found === 1 ? joos_create($table) : '',
                ];
            }

            if ($state['tables']['joos_schema_versions']['found'] === 1) {
                $state['log'] = $wpdb->get_results($wpdb->prepare(
                    'SELECT owner, migration FROM %i ORDER BY id',
                    $prefix . 'joos_schema_versions'
                ), ARRAY_A);
            }

            return $state;
        }

        function joos_pending(): array
        {
            joos_autoload();
            $pending = [];

            foreach (\JOOservices\Core\Adapter\WordPress\Cli\SiteSchema::reporter()->report()->owners() as $owner) {
                $pending[$owner->owner()] = $owner->ids();
            }

            return $pending;
        }
        PHP;

    /** @var array<string, mixed> */
    private static array $beforeBoot = [];

    /** @var array<string, mixed> */
    private static array $afterBoot = [];

    /** @var array<string, mixed> */
    private static array $notice = [];

    /** @var array{exitCode: int, stdout: string, stderr: string} */
    private static array $doctor = ['exitCode' => 1, 'stdout' => '', 'stderr' => ''];

    /** @var array<string, mixed> */
    private static array $afterDoctor = [];

    /** @var array{exitCode: int, stdout: string, stderr: string} */
    private static array $migrate = ['exitCode' => 1, 'stdout' => '', 'stderr' => ''];

    /** @var array<string, mixed> */
    private static array $afterMigrate = [];

    /** @var array{exitCode: int, stdout: string, stderr: string} */
    private static array $secondMigrate = ['exitCode' => 1, 'stdout' => '', 'stderr' => ''];

    /** @var array<string, mixed> */
    private static array $afterSecond = [];

    /** @var array<string, mixed> */
    private static array $owners = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::installProbe();

        self::$beforeBoot = Site::evaluate(self::HELPERS . <<<'PHP'

            global $wpdb;
            deactivate_plugins(JOOS_PLUGIN);

            foreach (JOOS_TABLES as $name) {
                $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->get_blog_prefix() . $name));
            }

            $active = get_option('active_plugins');

            if (!is_array($active)) {
                $active = [];
            }

            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }

            joos_result(['state' => joos_state(), 'tables' => $wpdb->get_col('SHOW TABLES')]);
            PHP);

        self::$afterBoot = Site::evaluate(self::HELPERS . <<<'PHP'

            global $wpdb;
            joos_autoload();
            joos_result([
                'booted' => \JOOservices\Core\Kernel\Kernel::booted(),
                'state' => joos_state(),
                'tables' => $wpdb->get_col('SHOW TABLES'),
                'pending' => joos_pending(),
            ]);
            PHP);

        self::$notice = Site::evaluate(self::HELPERS . <<<'PHP'

            wp_set_current_user(0);
            ob_start();
            do_action('admin_notices');
            $guest = (string) ob_get_clean();
            $adminUser = get_user_by('login', 'joos_core_admin');

            if (!$adminUser instanceof WP_User) {
                fwrite(STDERR, "The disposable site has no joos_core_admin user.\n");
                exit(1);
            }

            wp_set_current_user((int) $adminUser->ID);
            ob_start();
            do_action('admin_notices');
            $admin = (string) ob_get_clean();
            joos_result(['guest' => $guest, 'admin' => $admin, 'state' => joos_state(), 'pending' => joos_pending()]);
            PHP);

        self::$doctor = self::wp('joos', 'core', 'doctor');
        self::$afterDoctor = Site::evaluate(
            self::HELPERS . "\njoos_result(['state' => joos_state(), 'pending' => joos_pending()]);",
        );
        self::$migrate = self::wp('joos', 'core', 'migrate');
        self::$afterMigrate = Site::evaluate(
            self::HELPERS . "\njoos_result(['state' => joos_state(), 'pending' => joos_pending()]);",
        );
        self::$secondMigrate = self::wp('joos', 'core', 'migrate');
        self::$afterSecond = Site::evaluate(self::HELPERS . <<<'PHP'

            $adminUser = get_user_by('login', 'joos_core_admin');
            wp_set_current_user($adminUser instanceof WP_User ? (int) $adminUser->ID : 0);
            ob_start();
            do_action('admin_notices');
            $admin = (string) ob_get_clean();
            joos_result(['admin' => $admin, 'state' => joos_state(), 'pending' => joos_pending()]);
            PHP);
        self::$owners = Site::evaluate(self::HELPERS . <<<'PHP'

            global $wpdb;
            joos_autoload();
            $database = new \JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase($wpdb);
            $store = new \JOOservices\Core\Persistence\Migration\SchemaVersionStore($database);
            joos_result([
                'beforeCore' => $store->applied('core'),
                'beforePortfolio' => $store->applied('portfolio'),
                'wrotePortfolio' => $store->record('portfolio', '001_portfolio'),
                'wroteCore' => $store->record('core', '002_core_only'),
                'core' => $store->applied('core'),
                'portfolio' => $store->applied('portfolio'),
            ]);
            PHP);
    }

    public static function tearDownAfterClass(): void
    {
        self::compose(['exec', '-T', 'wordpress', 'rm', '-f', self::MU_PLUGIN], '');
        Site::evaluate("deactivate_plugins(JOOS_PLUGIN); joos_result([]);");
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAC2BootingTheKernelDoesNotApplyAPendingMigration(): void
    {
        self::assertTrue(self::$afterBoot['booted']);
        self::assertSame(self::$beforeBoot['tables'], self::$afterBoot['tables']);
        self::assertSame(self::state(self::$beforeBoot)['tables'], self::state(self::$afterBoot)['tables']);
        self::assertSame([], self::state(self::$afterBoot)['log']);
        self::assertSame(
            ['core' => ['2026120401_create_core_tables', '2026120801_module_state_message']],
            self::$afterBoot['pending'],
        );

        foreach (self::tables(self::$afterBoot) as $name => $table) {
            self::assertSame(0, $table['found'], $name);
        }
    }

    public function testAC2TheAdminNoticeAndTheDoctorReportThePendingMigration(): void
    {
        $admin = self::$notice['admin'];
        $guest = self::$notice['guest'];

        self::assertIsString($admin);
        self::assertIsString($guest);
        self::assertStringContainsString('class="notice notice-warning"', $admin);
        self::assertStringContainsString(
            'Migrations are outstanding. core: 2026120401_create_core_tables, '
            . '2026120801_module_state_message. Run wp joos core migrate.',
            $admin,
        );
        self::assertStringNotContainsString('Migrations are outstanding', $guest);
        self::assertSame(self::state(self::$afterBoot)['log'], self::state(self::$notice)['log']);
        self::assertSame(self::tables(self::$afterBoot), self::tables(self::$notice));

        self::assertSame(0, self::$doctor['exitCode'], self::$doctor['stdout'] . self::$doctor['stderr']);
        self::assertStringContainsString(
            'Warning: core: pending 2026120401_create_core_tables, 2026120801_module_state_message.',
            self::$doctor['stdout'] . self::$doctor['stderr'],
        );
        self::assertSame([], self::state(self::$afterDoctor)['log']);
        self::assertSame(self::tables(self::$afterBoot), self::tables(self::$afterDoctor));
        self::assertSame(
            ['core' => ['2026120401_create_core_tables', '2026120801_module_state_message']],
            self::$afterDoctor['pending'],
        );
    }

    public function testAC3WpJoosCoreMigrateAppliesPendingMigrationsAndReportsWhatItDid(): void
    {
        $output = self::$migrate['stdout'] . self::$migrate['stderr'];

        self::assertSame(0, self::$migrate['exitCode'], $output);
        self::assertStringContainsString(
            'Success: Applied core: 2026120401_create_core_tables, 2026120801_module_state_message.',
            $output,
        );
        self::assertSame(
            [
                ['owner' => 'core', 'migration' => '2026120401_create_core_tables'],
                ['owner' => 'core', 'migration' => '2026120801_module_state_message'],
            ],
            self::state(self::$afterMigrate)['log'],
        );
        self::assertSame(['core' => []], self::$afterMigrate['pending']);

        foreach (self::tables(self::$afterMigrate) as $name => $table) {
            self::assertSame(1, $table['found'], $name);
            self::assertNotSame('', $table['create'], $name);
        }

        $second = self::$secondMigrate['stdout'] . self::$secondMigrate['stderr'];

        self::assertSame(0, self::$secondMigrate['exitCode'], $second);
        self::assertStringContainsString('Success: No migrations were pending.', $second);
        self::assertSame(self::state(self::$afterMigrate)['log'], self::state(self::$afterSecond)['log']);
        self::assertSame(self::tables(self::$afterMigrate), self::tables(self::$afterSecond));
        self::assertSame(['core' => []], self::$afterSecond['pending']);
        self::assertIsString(self::$afterSecond['admin']);
        self::assertStringNotContainsString('Migrations are outstanding', self::$afterSecond['admin']);
    }

    public function testAC1TwoOwnersAdvanceIndependentlyOnTheSite(): void
    {
        self::assertSame(
            ['2026120401_create_core_tables', '2026120801_module_state_message'],
            self::$owners['beforeCore'],
        );
        self::assertSame([], self::$owners['beforePortfolio']);
        self::assertTrue(self::$owners['wrotePortfolio']);
        self::assertTrue(self::$owners['wroteCore']);
        self::assertSame(
            ['2026120401_create_core_tables', '2026120801_module_state_message', '002_core_only'],
            self::$owners['core'],
        );
        self::assertSame(['001_portfolio'], self::$owners['portfolio']);
    }

    /**
     * @param array<string, mixed> $run
     * @return array<string, mixed>
     */
    private static function state(array $run): array
    {
        $state = $run['state'] ?? [];

        /** @var array<string, mixed> $state */
        return $state;
    }

    /**
     * @param array<string, mixed> $run
     * @return array<string, array<string, mixed>>
     */
    private static function tables(array $run): array
    {
        $tables = self::state($run)['tables'] ?? [];

        /** @var array<string, array<string, mixed>> $tables */
        return $tables;
    }

    private static function installProbe(): void
    {
        $probe = tempnam(sys_get_temp_dir(), 'joos-schema-probe-');

        if ($probe === false) {
            throw new RuntimeException('Could not create a temporary file.');
        }

        file_put_contents(
            $probe,
            "<?php\n\ndeclare(strict_types=1);\n\nrequire_once " . var_export(self::AUTOLOAD, true) . ";\n"
            . "\\JOOservices\\Core\\Adapter\\WordPress\\Cli\\WpCliRegistrar::register();\n"
            . "\\JOOservices\\Core\\Adapter\\WordPress\\Admin\\PendingMigrationNotice::registerOnSite();\n",
        );

        try {
            $copied = self::compose(
                ['cp', $probe, 'wordpress:' . self::MU_PLUGIN],
                '',
            );

            if ($copied['exitCode'] !== 0) {
                throw new RuntimeException("Could not install the schema probe.\n{$copied['stderr']}");
            }

            $ready = self::compose(
                ['exec', '-T', 'wordpress', 'chmod', 'a+r', self::MU_PLUGIN],
                '',
            );

            if ($ready['exitCode'] !== 0) {
                throw new RuntimeException("Could not make the schema probe readable.\n{$ready['stderr']}");
            }
        } finally {
            unlink($probe);
        }
    }

    /**
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private static function wp(string ...$arguments): array
    {
        $command = ['run', '--rm', '-T', 'wpcli', 'wp', '--no-color'];

        foreach ($arguments as $argument) {
            $command[] = $argument;
        }

        return self::compose($command, '');
    }

    /**
     * @param list<string> $arguments
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private static function compose(array $arguments, string $input): array
    {
        $envFile = getenv('WP_TEST_ENV_FILE');
        $envFile = is_string($envFile) && $envFile !== '' ? $envFile : dirname(__DIR__, 2) . '/.env.test';
        $project = self::envValue($envFile, 'WP_TEST_PROJECT');
        $command = array_merge(
            [
                'docker', 'compose', '--project-name', $project, '--env-file', $envFile,
                '-f', dirname(__DIR__, 2) . '/compose.test.yaml',
            ],
            $arguments,
        );
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Could not start a process.');
        }

        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [
            'exitCode' => proc_close($process),
            'stdout' => is_string($stdout) ? $stdout : '',
            'stderr' => is_string($stderr) ? $stderr : '',
        ];
    }

    private static function envValue(string $file, string $name): string
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);

        foreach ($lines === false ? [] : $lines as $line) {
            if (str_starts_with($line, $name . '=')) {
                return trim(substr($line, strlen($name) + 1), "\"'");
            }
        }

        throw new RuntimeException($name . ' is missing from the test environment file.');
    }
}
