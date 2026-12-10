<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel;

use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\IdentityFixtures;
use JOOservices\Core\Tests\Unit\Cli\WpCliProbe;
use JOOservices\Core\Tests\Unit\Fixtures\RestRouteRecorder;
use JOOservices\Core\Kernel\Kernel;
use ReflectionMethod;
use JOOservices\Core\Capability\Registry\CoreCapabilities;
use JOOservices\Core\Http\CapabilityRoute;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class KernelTest extends TestCase
{
    /** @var list<string> */
    private array $roots = [];

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['joos_actions']);

        foreach ($this->roots as $root) {
            foreach (glob($root . '/build/*') ?: [] as $file) {
                unlink($file);
            }

            foreach (glob($root . '/*') ?: [] as $entry) {
                is_dir($entry) ? rmdir($entry) : unlink($entry);
            }

            rmdir($root);
        }

        $this->roots = [];
    }

    public function testTheContainerIsUnavailableBeforeBoot(): void
    {
        $this->expectException(\LogicException::class);

        Kernel::container();
    }

    public function testBootLoadsFallbackAndRegistersWordPressAdaptersOnce(): void
    {
        $this->defineWordPressStubs();
        require_once __DIR__ . '/../Fixtures/RestRouteRecorder.php';
        $GLOBALS['joos_actions'] = [];
        $GLOBALS['joos_scheduled'] = [];
        $GLOBALS['joos_meta_registered'] = [];
        WpCliProbe::reset();

        self::assertFalse(Kernel::booted());

        // An empty root of this test's own: the package root would make the result depend
        // on whether anyone had run the build, since build/ is not in the repository.
        $root = $this->emptyRoot();

        Kernel::bootFrom($root);
        Kernel::bootFrom($root);

        self::assertTrue(Kernel::booted());
        self::assertInstanceOf(RuntimeContainer::class, Kernel::container());
        self::assertFalse(Kernel::containerIsCompiled());
        self::assertInstanceOf(CapabilityRegistry::class, Kernel::container()->get(CapabilityRegistry::class));
        self::assertInstanceOf(ProblemRenderer::class, Kernel::container()->get(ProblemRenderer::class));
        // Core's own capabilities are registered by the boot itself, so every surface
        // carries them on a site with no module installed at all.
        self::assertSame(self::expectedCommands(), array_column(WpCliProbe::$commands, 0));
        $actions = $GLOBALS['joos_actions'];
        self::assertIsArray($actions);
        // Booting twice schedules once: the second boot is refused before it registers anything.
        self::assertSame([['daily', 'joos_core_retention_run']], $GLOBALS['joos_scheduled']);
        self::assertSame(
            [
                // The admin application's page: its menu entry and the scripts of its screen.
                'admin_menu',
                'admin_enqueue_scripts',
                'admin_notices',
                'admin_notices',
                'admin_notices',
                'joos_core_retention_run',
                // Every WordPress event that changes who holds what drops the cached
                // effective capabilities, because Core is not the only writer of them.
                'set_user_role',
                'add_user_role',
                'remove_user_role',
                'profile_update',
                'user_register',
                'deleted_user',
                // add_cap and remove_cap write the user's own map or the roles option
                // and fire no user event, so both stores are watched as well.
                'added_user_meta',
                'updated_user_meta',
                'deleted_user_meta',
                'added_option',
                'updated_option',
                'deleted_option',
                'rest_api_init',
            ],
            array_column($actions, 0),
        );

        // The entry WordPress calls, after a boot: it must change nothing, which is what
        // keeps a second plugins_loaded from registering the adapters twice.
        Kernel::boot();

        self::assertInstanceOf(RuntimeContainer::class, Kernel::container());
        self::assertSame(self::expectedCommands(), array_column(WpCliProbe::$commands, 0));
        self::assertSame(
            [
                // The admin application's page: its menu entry and the scripts of its screen.
                'admin_menu',
                'admin_enqueue_scripts',
                'admin_notices',
                'admin_notices',
                'admin_notices',
                'joos_core_retention_run',
                // Every WordPress event that changes who holds what drops the cached
                // effective capabilities, because Core is not the only writer of them.
                'set_user_role',
                'add_user_role',
                'remove_user_role',
                'profile_update',
                'user_register',
                'deleted_user',
                // add_cap and remove_cap write the user's own map or the roles option
                // and fire no user event, so both stores are watched as well.
                'added_user_meta',
                'updated_user_meta',
                'deleted_user_meta',
                'added_option',
                'updated_option',
                'deleted_option',
                'rest_api_init',
            ],
            array_column((array) $GLOBALS['joos_actions'], 0),
        );

        // The hook the boot registered is what turns the kernel's own registry into routes.
        $registry = Kernel::container()->get(CapabilityRegistry::class);
        self::assertInstanceOf(CapabilityRegistry::class, $registry);
        $registry->register(IdentityFixtures::contract('manage_options'), IdentityFixtures::handlerContainer());
        // Found by its hook name rather than by its position: the boot registers more
        // actions as Core grows, and this test is about the REST one.
        $restHook = self::callbackOf($actions, 'rest_api_init');

        $restHook();

        self::assertSame(
            self::expectedRoutes('joos/v1/capabilities/profile/get/v1'),
            RestRouteRecorder::$routes,
        );

        RestRouteRecorder::$accepts = false;
        $this->expectException(RuntimeException::class);
        // The first route the hook registers is Core's own, so that is the capability a
        // refusal names.
        $this->expectExceptionMessage('settings.get@v1');

        $restHook();
    }

    public function testBootTakesNoArgumentSoAWordPressHookCannotChangeWhereItLooks(): void
    {
        // WordPress passes the hook's own argument to every callback, an empty string for
        // plugins_loaded. A parameter on boot() would be filled with it, and the kernel
        // would look for the compiled container in the wrong place on every real request.
        $boot = new ReflectionMethod(Kernel::class, 'boot');

        self::assertSame(0, $boot->getNumberOfParameters());
    }

    /**
     * A directory of this test's own, with no compiled container in it.
     */
    private function emptyRoot(): string
    {
        $root = sys_get_temp_dir() . '/joos-kernel-' . bin2hex(random_bytes(6));

        if (!mkdir($root)) {
            throw new RuntimeException('Could not create a root for the test.');
        }

        $this->roots[] = $root;

        return $root;
    }

    private function defineWordPressStubs(bool $withWpCli = true): void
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

        if (!function_exists('wp_next_scheduled')) {
            $this->defineFunction(
                <<<'PHP'
                function wp_next_scheduled(string $hook): int|false
                {
                    return false;
                }

                function wp_schedule_event(int $timestamp, string $recurrence, string $hook): bool
                {
                    $GLOBALS['joos_scheduled'][] = [$recurrence, $hook];

                    return true;
                }
                PHP,
            );
        }

        // The shared fixture, not a stub of this test's own: Core's own meta keys are
        // registered during boot, and one declaration keeps every suite on the same one.
        require_once __DIR__ . '/../Fixtures/meta-registration.php';

        if (!function_exists('add_filter')) {
            $this->defineFunction(
                <<<'PHP'
                function add_filter(
                    string $hook_name,
                    callable $callback,
                    int $priority = 10,
                    int $accepted_args = 1,
                ): void
                {
                    $GLOBALS['joos_filters'][] = [$hook_name, $callback, $priority, $accepted_args];
                }
                PHP,
            );
        }

        if ($withWpCli && !class_exists('WP_CLI', false)) {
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

    /**
     * The commands the boot must register: Core's own four, then one per capability.
     *
     * It is derived from the declaration rather than written out, because a list written
     * out here has to be edited by every ticket that adds a capability, and such an edit
     * proves nothing. Derived, the assertion says the rule: every registered contract
     * gets a command, and nothing else does.
     *
     * @return list<string>
     */
    private static function expectedCommands(): array
    {
        $commands = ['joos core migrate', 'joos core doctor', 'joos core retention:run', 'joos core container:warm'];

        foreach (CoreCapabilities::contracts() as $contract) {
            if ($contract->exposure->wpCli) {
                $commands[] = 'joos core ' . $contract->key->toString();
            }
        }

        return $commands;
    }

    /**
     * The callback the boot registered for one hook.
     *
     * @param array<mixed> $actions
     */
    private static function callbackOf(array $actions, string $hook): callable
    {
        foreach ($actions as $action) {
            if (!is_array($action) || ($action[0] ?? null) !== $hook) {
                continue;
            }

            $callback = $action[1] ?? null;
            self::assertIsCallable($callback);

            return $callback;
        }

        self::fail('The boot registered nothing for ' . $hook . '.');
    }

    /**
     * The REST routes the hook must register, in the order the registry holds them, with
     * the one this test registers itself at the end.
     *
     * @return list<string>
     */
    private static function expectedRoutes(string ...$extra): array
    {
        $routes = [];

        foreach (CoreCapabilities::contracts() as $contract) {
            if ($contract->exposure->rest) {
                $routes[] = 'joos/v1' . CapabilityRoute::path($contract->key);
            }
        }

        return array_values([...$routes, ...$extra]);
    }
}
