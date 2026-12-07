<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel;

use JOOservices\Core\Adapter\WordPress\Admin\FailedModuleNotice;
use JOOservices\Core\Adapter\WordPress\Admin\SiteFailedModules;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use wpdb;

final class FailedModuleNoticeTest extends TestCase
{
    private wpdb $wpdb;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__) . '/Fixtures/wpdb.php';
    }

    protected function setUp(): void
    {
        $this->wpdb = new wpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
        $GLOBALS['joos_actions'] = [];
        $GLOBALS['joos_can'] = false;
        $this->defineHooks();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['joos_actions'], $GLOBALS['joos_can']);
    }

    public function testTheFailureIsShownToAnAdministratorAndEscaped(): void
    {
        $this->wpdb->resultsResult = [[
            'module' => 'broken',
            'state' => 'failed',
            'version' => '1.0.0',
            'message' => '<script>"alert"</script>',
            'updated_at' => '2026-12-08 00:00:00',
        ]];
        $GLOBALS['joos_can'] = true;
        FailedModuleNotice::registerOnSite();

        ob_start();
        $this->registeredCallback()();
        $html = ob_get_clean();

        self::assertIsString($html);
        self::assertStringContainsString('class="notice notice-warning"', $html);
        self::assertStringContainsString(
            'Module &quot;broken&quot; failed to boot: &lt;script&gt;&quot;alert&quot;&lt;/script&gt;',
            $html,
        );
        self::assertStringNotContainsString('<script>', $html);
    }

    public function testNothingIsShownWhenEveryModuleBooted(): void
    {
        $GLOBALS['joos_can'] = true;
        FailedModuleNotice::registerOnSite();

        ob_start();
        $this->registeredCallback()();
        $html = ob_get_clean();

        self::assertSame('', $html);
    }

    public function testAVisitorDoesNotSeeTheFailure(): void
    {
        $this->wpdb->resultsResult = [[
            'module' => 'broken',
            'state' => 'failed',
            'version' => '1.0.0',
            'message' => 'exploded',
            'updated_at' => '2026-12-08 00:00:00',
        ]];
        FailedModuleNotice::registerOnSite();

        ob_start();
        $this->registeredCallback()();
        $html = ob_get_clean();

        self::assertSame('', $html);
    }

    public function testThereIsNothingToSayWithoutTheWordPressDatabase(): void
    {
        unset($GLOBALS['wpdb']);

        self::assertSame('', SiteFailedModules::text());
    }

    private function defineHooks(): void
    {
        if (function_exists('add_action') && function_exists('current_user_can')) {
            return;
        }

        $this->defineFunction(
            <<<'PHP'
            if (!function_exists('add_action')) {
                function add_action(
                    string $hook_name,
                    callable $callback,
                    int $priority = 10,
                    int $accepted_args = 1,
                ): void {
                    $GLOBALS['joos_actions'][] = [$hook_name, $callback, $priority, $accepted_args];
                }
            }

            if (!function_exists('current_user_can')) {
                function current_user_can(string $capability, mixed ...$args): bool
                {
                    return ($GLOBALS['joos_can'] ?? false) === true && $capability === 'manage_options';
                }
            }
            PHP,
        );
    }

    private function defineFunction(string $source): void
    {
        $path = tempnam(sys_get_temp_dir(), 'joos-failed-notice-');

        if (!is_string($path)) {
            throw new RuntimeException('Could not create the WordPress hook stub.');
        }

        $script = $path . '.php';

        if (!rename($path, $script)) {
            throw new RuntimeException('Could not name the WordPress hook stub.');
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

        if (!is_array($registered) || !is_callable($registered[1] ?? null)) {
            throw new RuntimeException('The notice was not registered.');
        }

        self::assertSame('admin_notices', $registered[0]);

        return $registered[1];
    }
}
