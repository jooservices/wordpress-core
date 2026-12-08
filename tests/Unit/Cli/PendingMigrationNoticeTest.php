<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cli;

use JOOservices\Core\Adapter\WordPress\Admin\PendingMigrationNotice;
use JOOservices\Core\Tests\Unit\Fixtures\DbDeltaRecorder;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use wpdb;

final class PendingMigrationNoticeTest extends TestCase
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
        unset($GLOBALS['joos_actions'], $GLOBALS['joos_can']);
        DbDeltaRecorder::$calls = [];
        $this->defineHooks();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['joos_actions'], $GLOBALS['joos_can']);
        DbDeltaRecorder::$calls = [];
        parent::tearDown();
    }

    public function testShowsTheOutstandingMigrationsOnlyToAnAdministrator(): void
    {
        PendingMigrationNotice::registerOnSite();
        $callback = $this->registeredCallback();

        $GLOBALS['joos_can'] = false;
        ob_start();
        $callback();
        $hidden = ob_get_clean();

        self::assertSame('', $hidden);
        self::assertSame([], DbDeltaRecorder::$calls);

        $GLOBALS['joos_can'] = true;
        ob_start();
        $callback();
        $html = ob_get_clean();

        self::assertIsString($html);
        self::assertStringContainsString('class="notice notice-warning"', $html);
        self::assertStringContainsString(
            'Migrations are outstanding. core: 2026120401_create_core_tables, '
            . '2026120801_module_state_message. Run wp joos core migrate.',
            $html,
        );
        self::assertSame([], DbDeltaRecorder::$calls);
    }

    public function testSaysNothingWhenTheSchemaIsCurrent(): void
    {
        $this->wpdb->varResult = 'wp_joos_schema_versions';
        $this->wpdb->colResult = ['2026120401_create_core_tables', '2026120801_module_state_message'];
        $GLOBALS['joos_can'] = true;
        PendingMigrationNotice::registerOnSite();

        ob_start();
        $this->registeredCallback()();
        $html = ob_get_clean();

        self::assertSame('', $html);
        self::assertSame([], DbDeltaRecorder::$calls);
    }

    public function testEscapesTheNoticeText(): void
    {
        $GLOBALS['joos_can'] = true;
        $notice = new PendingMigrationNotice(static fn (): string => 'core: <script>"alert"</script>');
        $notice->register();

        ob_start();
        $this->registeredCallback()();
        $html = ob_get_clean();

        self::assertIsString($html);
        self::assertStringContainsString('core: &lt;script&gt;&quot;alert&quot;&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
    }

    private function defineHooks(): void
    {
        if (function_exists('add_action')) {
            return;
        }

        $this->defineFunction(
            <<<'PHP'
            function add_action(string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1): void
            {
                $GLOBALS['joos_actions'][] = [$hook_name, $callback, $priority, $accepted_args];
            }

            function current_user_can(string $capability, mixed ...$args): bool
            {
                return ($GLOBALS['joos_can'] ?? false) === true && $capability === 'manage_options';
            }
            PHP,
        );
    }

    private function defineFunction(string $source): void
    {
        $path = tempnam(sys_get_temp_dir(), 'joos-hook-');

        if (!is_string($path)) {
            throw new RuntimeException('Could not create a temporary file.');
        }

        $script = $path . '.php';

        if (!rename($path, $script)) {
            throw new RuntimeException('Could not name the temporary function file.');
        }

        file_put_contents($script, "<?php\n\ndeclare(strict_types=1);\n\n" . $source . "\n");

        try {
            require $script;
        } finally {
            unlink($script);
        }
    }

    private function registeredCallback(): callable
    {
        $actions = $GLOBALS['joos_actions'] ?? null;

        if (!is_array($actions) || $actions === []) {
            throw new RuntimeException('The notice was not registered.');
        }

        $registered = $actions[array_key_last($actions)];

        if (!is_array($registered)) {
            throw new RuntimeException('The notice was not registered.');
        }

        $hook = $registered[0] ?? null;
        $callback = $registered[1] ?? null;
        $priority = $registered[2] ?? null;

        if (!is_string($hook) || !is_callable($callback) || !is_int($priority)) {
            throw new RuntimeException('The registered notice is not a hook callback.');
        }

        self::assertSame('admin_notices', $hook);
        self::assertSame(10, $priority);

        return $callback;
    }
}
