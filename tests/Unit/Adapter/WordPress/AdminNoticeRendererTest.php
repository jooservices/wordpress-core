<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress;

use JOOservices\Core\Adapter\WordPress\AdminNoticeRenderer;
use PHPUnit\Framework\TestCase;

final class AdminNoticeRendererTest extends TestCase
{
    private const MESSAGE = 'JOOservices WordPress Core requires WordPress 6.9 or newer. '
        . 'This site is running WordPress 6.8<script>"alert"</script>.';

    protected function tearDown(): void
    {
        unset($GLOBALS['joos_actions'], $GLOBALS['joos_can']);
        parent::tearDown();
    }

    public function testShowsTheNoticeOnlyToAnAdministratorWhenWordPressHooksExist(): void
    {
        $renderer = new AdminNoticeRenderer();

        $renderer->render('');
        $renderer->render(self::MESSAGE);

        self::assertArrayNotHasKey('joos_actions', $GLOBALS);

        $this->defineFunction(
            <<<'PHP'
            function add_action(string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1): void
            {
                $GLOBALS['joos_actions'][] = [$hook_name, $callback, $priority, $accepted_args];
            }
            PHP,
        );

        $renderer->render('');

        self::assertArrayNotHasKey('joos_actions', $GLOBALS);

        $renderer->render(self::MESSAGE);

        $callback = $this->registeredCallback();

        ob_start();
        $callback();
        $withoutCapability = ob_get_clean();

        self::assertSame('', $withoutCapability);

        $this->defineFunction(
            <<<'PHP'
            function current_user_can(string $capability, mixed ...$args): bool
            {
                return ($GLOBALS['joos_can'] ?? false) === true && $capability === 'manage_options';
            }
            PHP,
        );

        $GLOBALS['joos_can'] = false;
        ob_start();
        $callback();
        $hidden = ob_get_clean();

        self::assertSame('', $hidden);

        $GLOBALS['joos_can'] = true;
        ob_start();
        $callback();
        $html = ob_get_clean();

        self::assertIsString($html);
        self::assertStringContainsString('class="notice notice-error"', $html);
        self::assertStringContainsString('requires WordPress 6.9 or newer', $html);
        self::assertStringContainsString('6.8&lt;script&gt;&quot;alert&quot;&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
    }

    private function defineFunction(string $source): void
    {
        $path = tempnam(sys_get_temp_dir(), 'joos-hook-');

        if (!is_string($path)) {
            throw new \RuntimeException('Could not create a temporary file.');
        }

        $script = $path . '.php';

        if (!rename($path, $script)) {
            throw new \RuntimeException('Could not name the temporary function file.');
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

        if (!is_array($actions)) {
            throw new \RuntimeException('The notice was not registered.');
        }

        $registered = $actions[0] ?? null;

        if (!is_array($registered)) {
            throw new \RuntimeException('The notice was not registered.');
        }

        $hook = $registered[0] ?? null;
        $callback = $registered[1] ?? null;
        $priority = $registered[2] ?? null;

        if (!is_string($hook) || !is_callable($callback) || !is_int($priority)) {
            throw new \RuntimeException('The registered notice is not a hook callback.');
        }

        self::assertSame('admin_notices', $hook);
        self::assertSame(10, $priority);
        self::assertCount(1, $actions);

        return $callback;
    }
}
