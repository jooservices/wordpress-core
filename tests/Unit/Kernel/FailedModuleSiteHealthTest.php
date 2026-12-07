<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel;

use JOOservices\Core\Adapter\WordPress\Admin\FailedModuleSiteHealth;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use wpdb;

final class FailedModuleSiteHealthTest extends TestCase
{
    private wpdb $wpdb;

    private FailedModuleSiteHealth $health;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__) . '/Fixtures/wpdb.php';
    }

    protected function setUp(): void
    {
        $this->wpdb = new wpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
        $GLOBALS['joos_filters'] = [];
        $this->health = new FailedModuleSiteHealth();
        $this->defineFilter();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['joos_filters']);
    }

    public function testAFailureIsCriticalAndNamesTheModuleAndItsMessage(): void
    {
        $this->wpdb->resultsResult = [[
            'module' => 'broken',
            'state' => 'failed',
            'version' => '1.0.0',
            'message' => '<script>"alert"</script>',
            'updated_at' => '2026-12-08 00:00:00',
        ]];

        $result = $this->health->run();

        self::assertSame('critical', $result['status']);
        self::assertSame('joos_failed_modules', $result['test']);
        self::assertIsString($result['description']);
        self::assertStringContainsString(
            'Module &quot;broken&quot; failed to boot: &lt;script&gt;&quot;alert&quot;&lt;/script&gt;',
            $result['description'],
        );
        self::assertStringNotContainsString('<script>', $result['description']);
    }

    public function testEveryModuleBootingIsGood(): void
    {
        $result = $this->health->run();

        $description = $result['description'] ?? null;

        if (!is_string($description)) {
            throw new RuntimeException('Site Health returned no description.');
        }

        self::assertSame('good', $result['status']);
        self::assertSame('Every module booted.', strip_tags($description));
    }

    public function testTheTestIsAddedBesideTheOnesAlreadyThere(): void
    {
        $tests = $this->health->register([
            'direct' => ['php_version' => ['label' => 'PHP']],
            'async' => [],
        ]);

        self::assertIsArray($tests['direct']);
        self::assertArrayHasKey('php_version', $tests['direct']);
        self::assertArrayHasKey('joos_failed_modules', $tests['direct']);
    }

    public function testTheTestIsAddedWhenSiteHealthHasNoDirectListYet(): void
    {
        $tests = $this->health->register(['async' => []]);

        self::assertIsArray($tests['direct']);
        self::assertArrayHasKey('joos_failed_modules', $tests['direct']);
    }

    public function testADirectListThatIsNotAListIsReplaced(): void
    {
        $tests = $this->health->register(['direct' => 'nope']);

        self::assertIsArray($tests['direct']);
        self::assertArrayHasKey('joos_failed_modules', $tests['direct']);
    }

    public function testRegisterOnSiteHooksTheTest(): void
    {
        FailedModuleSiteHealth::registerOnSite();

        // add_filter is a process-wide stand-in. The identity fixture records the hook
        // name; the stub this test defines records the arguments. Either one is the hook.
        $filters = $GLOBALS['joos_filters'] ?? null;

        if (is_array($filters) && $filters !== []) {
            $registered = $filters[array_key_last($filters)];

            if (!is_array($registered)) {
                throw new RuntimeException('The Site Health test was not hooked.');
            }

            self::assertSame('site_status_tests', $registered[0]);

            return;
        }

        if (!class_exists(\JOOservices\Core\Tests\Unit\Fixtures\WordPressIdentity::class, false)) {
            throw new RuntimeException('The Site Health test was not hooked.');
        }

        self::assertContains(
            'add_filter:site_status_tests',
            \JOOservices\Core\Tests\Unit\Fixtures\WordPressIdentity::$calls,
        );
    }

    private function defineFilter(): void
    {
        if (function_exists('add_filter')) {
            return;
        }

        $path = tempnam(sys_get_temp_dir(), 'joos-site-health-');

        if (!is_string($path)) {
            throw new RuntimeException('Could not create the WordPress hook stub.');
        }

        $script = $path . '.php';

        if (!rename($path, $script)) {
            throw new RuntimeException('Could not name the WordPress hook stub.');
        }

        file_put_contents($script, <<<'PHP'
        <?php

        declare(strict_types=1);

        function add_filter(
            string $hook_name,
            callable $callback,
            int $priority = 10,
            int $accepted_args = 1,
        ): void {
            $GLOBALS['joos_filters'][] = [$hook_name, $callback, $priority, $accepted_args];
        }
        PHP);

        try {
            require $script;
        } finally {
            unlink($script);
        }
    }
}
