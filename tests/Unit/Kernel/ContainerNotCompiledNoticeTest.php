<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel;

use JOOservices\Core\Adapter\WordPress\Admin\ContainerNotCompiledNotice;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ContainerNotCompiledNoticeTest extends TestCase
{
    protected function setUp(): void
    {
        $this->defineHooks();
        $GLOBALS['joos_actions'] = [];
        $GLOBALS['joos_can'] = false;
    }

    public function testItShowsTheUncompiledStateOnlyToAdministrators(): void
    {
        ContainerNotCompiledNotice::registerOnSite(true);
        self::assertSame([], $GLOBALS['joos_actions']);

        ContainerNotCompiledNotice::registerOnSite(false);
        $callback = $this->registeredCallback();

        ob_start();
        $callback();
        $hidden = ob_get_clean();

        self::assertSame('', $hidden);

        $GLOBALS['joos_can'] = true;
        ob_start();
        $callback();
        $html = ob_get_clean();

        self::assertIsString($html);
        self::assertStringContainsString('class="notice notice-warning"', $html);
        self::assertStringContainsString('The Core service container is not compiled.', $html);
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
                ): void
                {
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
        $path = tempnam(sys_get_temp_dir(), 'joos-container-notice-');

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
        $actions = $GLOBALS['joos_actions'] ?? [];

        if (!is_array($actions)) {
            throw new RuntimeException('The uncompiled-container notice hooks are unavailable.');
        }

        $last = array_key_last($actions);

        if ($last === null) {
            throw new RuntimeException('The uncompiled-container notice was not registered.');
        }

        $registered = $actions[$last];

        if (!is_array($registered) || !is_callable($registered[1] ?? null)) {
            throw new RuntimeException('The uncompiled-container notice was not registered.');
        }

        return $registered[1];
    }
}
