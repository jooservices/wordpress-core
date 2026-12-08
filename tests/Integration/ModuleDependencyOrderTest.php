<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Proves the boot order and the refusals on a real WordPress. Three must-use plugins register
 * modules the way separately installed extensions would, in the order WordPress loads them
 * (alphabetically), so "shipping" registers before the "billing" it depends on. The plugins
 * are rewritten per test; only what the hook collected and the manifests say reaches the plan.
 */
final class ModuleDependencyOrderTest extends TestCase
{
    private const MU_DIRECTORY = '/var/www/html/wp-content/mu-plugins';

    private const MODULE_DIRECTORY = '/var/www/html/wp-content/joos-test-order';

    private const PLUGIN_DIR = '/var/www/html/wp-content/plugins/jooservices-core';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        // These tests collect the hook themselves. Core stays inactive so a plugin
        // left active by an earlier test cannot fire the hook before they do.
        Site::deactivatePlugin();
    }

    public static function tearDownAfterClass(): void
    {
        Site::evaluate(self::remove());
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        Site::evaluate(self::remove());
        parent::tearDown();
    }

    public function testThreeModulesWithADeclaredChainBootDependenciesFirst(): void
    {
        // Registered shipping, billing, tax; shipping needs billing, billing needs tax.
        Site::evaluate(self::install(['shipping' => ['billing'], 'billing' => ['tax'], 'tax' => []]));

        $result = Site::evaluate(self::plan());

        self::assertSame(['shipping', 'billing', 'tax'], $result['registered']);
        self::assertSame(['tax', 'billing', 'shipping'], $result['order']);
        self::assertSame([], $result['refusals']);
    }

    public function testIntroducingACycleNamesItAndLetsTheOthersBoot(): void
    {
        Site::evaluate(self::install([
            'shipping' => ['billing'],
            'billing' => ['tax'],
            'tax' => ['shipping'],
            'search' => [],
        ]));

        $result = Site::evaluate(self::plan());

        self::assertSame(['search'], $result['order']);
        $path = 'shipping -> billing -> tax -> shipping';
        $expected = [];

        foreach (['shipping', 'billing', 'tax'] as $key) {
            $message = 'Module "' . $key . '" is in a dependency cycle: ' . $path . '.';
            $expected[] = [$key, 'joos.module.dependency_cycle', $message];
        }

        self::assertSame($expected, $result['refusals']);
    }

    public function testAMissingDependencyRefusesOnlyItsDependent(): void
    {
        Site::evaluate(self::install(['shipping' => ['ghost'], 'billing' => [], 'tax' => ['billing']]));

        $result = Site::evaluate(self::plan());

        self::assertSame(['billing', 'tax'], $result['order']);
        $message = 'Module "shipping" depends on "ghost", which is not registered.';

        self::assertSame([['shipping', 'joos.module.dependency_missing', $message]], $result['refusals']);
    }

    /**
     * One must-use plugin per module, named so WordPress loads them in the given order, plus
     * the manifest each one points at.
     *
     * @param array<string, list<string>> $graph module key => keys it depends on, in registration order
     */
    private static function install(array $graph): string
    {
        $directory = self::MODULE_DIRECTORY;
        $php = self::autoload()
            . "\$semver = \\JOOservices\\Core\\Module\\SemVer::parse(\\JOOservices\\Core\\Module\\CoreVersion"
            . '::fromPluginHeader(' . var_export(self::PLUGIN_DIR . '/jooservices-core.php', true) . "));\n"
            . "if (!is_dir('{$directory}')) { mkdir('{$directory}', 0777, true); }\n";
        $position = 0;

        foreach ($graph as $key => $dependencies) {
            $manifest = var_export(
                "{$directory}/{$key}.json",
                true,
            );
            $loader = "<?php\nadd_action('joos_core/register_modules', static function (\$registrar): void {\n"
                . "    \$registrar->register('{$key}', {$manifest});\n});\n";
            $loaderPath = self::MU_DIRECTORY . '/joos-order-' . $position++ . '-' . $key . '.php';
            $php .= 'file_put_contents(' . $manifest . ", json_encode([\n"
                . "    'key' => '{$key}', 'version' => '1.0.0',\n"
                . "    'core' => '^' . \$semver->major . '.' . \$semver->minor,\n"
                . "    'requires' => ['php' => '^8.3', 'modules' => " . var_export($dependencies, true) . "],\n"
                . "    'owns' => ['tables' => []], 'capabilities' => [],\n]));\n"
                . 'file_put_contents(' . var_export($loaderPath, true) . ', ' . var_export($loader, true) . ");\n"
                . 'chmod(' . var_export($loaderPath, true) . ", 0644);\n";
        }

        return $php . 'joos_result([]);';
    }

    private static function remove(): string
    {
        $directory = self::MODULE_DIRECTORY;

        return "foreach (glob('{$directory}/*') ?: [] as \$file) { unlink(\$file); }\n@rmdir('{$directory}');\n"
            . "foreach (glob('" . self::MU_DIRECTORY . "/joos-order-*.php') ?: [] as \$file) { unlink(\$file); }\n"
            . 'joos_result([]);';
    }

    private static function autoload(): string
    {
        return "require_once '" . self::PLUGIN_DIR . "/vendor/autoload.php';\n";
    }

    private static function plan(): string
    {
        return self::autoload() . <<<'PHP'
        $registry = (new \JOOservices\Core\Adapter\WordPress\Module\WordPressModuleHook())->collect();
        $validator = new \JOOservices\Core\Module\ModuleRegistryValidator(
            new \JOOservices\Core\Capability\Registry\CapabilityRegistry(),
            \JOOservices\Core\Module\CoreVersion::fromPluginHeader(
                '/var/www/html/wp-content/plugins/jooservices-core/jooservices-core.php',
            ),
            \JOOservices\Core\Module\ClaimLedger::core(),
        );
        $plan = (new \JOOservices\Core\Module\ModuleDependencyOrder())->plan($validator->validate($registry));

        joos_result([
            'registered' => $registry->keys(),
            'order' => $plan->order,
            'refusals' => array_map(
                static fn ($refusal) => [$refusal->key, $refusal->code, $refusal->message],
                $plan->refusals,
            ),
        ]);
        PHP;
    }
}
