<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel;

use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use JOOservices\Core\Tests\Unit\Cli\WpCliProbe;
use JOOservices\Core\Kernel\Kernel;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class KernelTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['joos_actions']);
    }

    public function testTheContainerIsUnavailableBeforeBoot(): void
    {
        $this->expectException(\LogicException::class);

        Kernel::container();
    }

    public function testBootLoadsFallbackAndRegistersWordPressAdaptersOnce(): void
    {
        $this->defineWordPressStubs();
        $GLOBALS['joos_actions'] = [];
        WpCliProbe::reset();

        self::assertFalse(Kernel::booted());

        Kernel::boot();
        Kernel::boot();

        self::assertTrue(Kernel::booted());
        self::assertInstanceOf(RuntimeContainer::class, Kernel::container());
        self::assertFalse(Kernel::containerIsCompiled());
        self::assertInstanceOf(CapabilityRegistry::class, Kernel::container()->get(CapabilityRegistry::class));
        self::assertInstanceOf(ProblemRenderer::class, Kernel::container()->get(ProblemRenderer::class));
        self::assertSame(['joos core migrate', 'joos core doctor'], array_column(WpCliProbe::$commands, 0));
        $actions = $GLOBALS['joos_actions'];
        self::assertIsArray($actions);
        self::assertSame(['admin_notices', 'admin_notices'], array_column($actions, 0));
    }

    private function defineWordPressStubs(): void
    {
        require_once __DIR__ . '/../Fixtures/wpdb.php';
        $GLOBALS['wpdb'] = new \wpdb();

        if (!function_exists('add_action')) {
            $this->defineFunction(
                <<<'PHP'
                function add_action(
                    string $hook_name,
                    callable $callback,
                    int $priority = 10,
                    int $accepted_args = 1,
                ): void
                {
                    $GLOBALS['joos_actions'][] = [$hook_name, $callback, $priority, $accepted_args];
                }
                PHP,
            );
        }

        if (!class_exists('WP_CLI', false)) {
            $this->defineFunction(
                <<<'PHP'
                class WP_CLI
                {
                    public static function add_command(string $name, callable $callable, array $args = []): void
                    {
                        \JOOservices\Core\Tests\Unit\Cli\WpCliProbe::addCommand($name, $callable);
                    }

                    public static function warning(string $message): void
                    {
                        \JOOservices\Core\Tests\Unit\Cli\WpCliProbe::output('warning', $message);
                    }

                    public static function success(string $message): void
                    {
                        \JOOservices\Core\Tests\Unit\Cli\WpCliProbe::output('success', $message);
                    }
                }
                PHP,
            );
        }
    }

    private function defineFunction(string $source): void
    {
        $path = tempnam(sys_get_temp_dir(), 'joos-kernel-hooks-');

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
}
