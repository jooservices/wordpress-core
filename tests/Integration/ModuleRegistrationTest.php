<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Proves joos_core/register_modules on a real WordPress. Two must-use plugins register
 * modules the way two separately installed extensions would; a third registers a key
 * the first already took. WordPress loads must-use plugins alphabetically, so "primary"
 * registers before "second" and is the one named as the original owner.
 */
final class ModuleRegistrationTest extends TestCase
{
    private const MU_DIRECTORY = '/var/www/html/wp-content/mu-plugins';

    private const MODULE_DIRECTORY = '/var/www/html/wp-content/joos-test-modules';

    private const PLUGIN_DIR = '/var/www/html/wp-content/plugins/jooservices-core';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        // These tests collect the hook themselves. Core stays inactive so a plugin
        // left active by an earlier test cannot fire the hook before they do.
        Site::deactivatePlugin();
        Site::evaluate(self::writeModules());
    }

    public static function tearDownAfterClass(): void
    {
        Site::evaluate(self::removeModules());
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        Site::evaluate(self::removeMustUsePlugin('joos-modules-second.php'));
        parent::tearDown();
    }

    public function testTwoModulesRegisteredFromOnePluginAreCollectedAndValidated(): void
    {
        $result = Site::evaluate(self::collect());

        self::assertSame(['billing', 'shipping'], $result['keys']);
        self::assertSame(['billing', 'shipping'], $result['validated']);
        self::assertSame(1, $result['fired']);
    }

    public function testTheSameKeyFromAnotherPluginIsRefusedWithTheDuplicateNamed(): void
    {
        Site::evaluate(self::installSecondPlugin());

        $result = Site::evaluate(self::collectCatchingRefusal());

        self::assertSame('joos.module.duplicate', $result['code']);
        self::assertSame(
            'Module "billing" is already registered from "' . self::MODULE_DIRECTORY . '/billing.json"; "'
            . self::MODULE_DIRECTORY . '/billing-fork.json" cannot register it again.',
            $result['message'],
        );
    }

    public function testTheRegistryAfterBootCannotBeAddedTo(): void
    {
        $result = Site::evaluate(self::collectThenTryToAdd());

        self::assertSame('joos.module.registry_closed', $result['code']);
        self::assertSame(
            'The module registry is closed; "late" was registered after boot.',
            $result['message'],
        );
        self::assertSame(['billing', 'shipping'], $result['keys']);
    }

    public function testTheHookFiresOnce(): void
    {
        $result = Site::evaluate(self::collectTwice());

        self::assertSame('joos.module.registry_closed', $result['code']);
        self::assertSame(1, $result['fired']);
    }

    private static function autoload(): string
    {
        return "require_once '" . self::PLUGIN_DIR . "/vendor/autoload.php';\n";
    }

    /**
     * Two manifests and the must-use plugin that registers them. The plugin also keeps the
     * registrar it was given, the way a careless extension could, so the test can try to
     * add through it after boot.
     */
    private static function writeModules(): string
    {
        $directory = self::MODULE_DIRECTORY;
        $loader = "<?php\nadd_action('joos_core/register_modules', static function (\$registrar): void {\n"
            . "    \$GLOBALS['joos_kept_registrar'] = \$registrar;\n"
            . "    \$registrar->register('billing', '{$directory}/billing.json');\n"
            . "    \$registrar->register('shipping', '{$directory}/shipping.json');\n});\n";
        $loaderPath = self::MU_DIRECTORY . '/joos-modules-primary.php';

        $semver = '\\JOOservices\\Core\\Module\\SemVer';
        $header = '\\JOOservices\\Core\\Module\\CoreVersion';
        $pluginFile = var_export(self::PLUGIN_DIR . '/jooservices-core.php', true);

        return self::autoload()
            . "\$version = {$semver}::parse({$header}::fromPluginHeader({$pluginFile}));\n"
            . "if (!is_dir('{$directory}')) { mkdir('{$directory}', 0777, true); }\n"
            . "foreach (['billing' => 'joos_billing_invoices', 'shipping' => 'joos_shipping_labels'] "
            . "as \$key => \$table) {\n"
            . "    file_put_contents('{$directory}/' . \$key . '.json', json_encode([\n"
            . "        'key' => \$key, 'version' => '1.0.0',\n"
            . "        'core' => '^' . \$version->major . '.' . \$version->minor,\n"
            . "        'requires' => ['php' => '^8.3', 'modules' => []],\n"
            . "        'owns' => ['tables' => [\$table]], 'capabilities' => [],\n"
            . "    ]));\n}\n"
            . "file_put_contents('{$directory}/billing-fork.json', '{}');\n"
            . 'file_put_contents(' . var_export($loaderPath, true) . ', ' . var_export($loader, true) . ");\n"
            . "chmod('{$loaderPath}', 0644);\njoos_result([]);";
    }

    private static function installSecondPlugin(): string
    {
        $source = "<?php\nadd_action('joos_core/register_modules', static function (\$registrar): void {\n"
            . "    \$registrar->register('billing', '" . self::MODULE_DIRECTORY . "/billing-fork.json');\n});\n";
        $literal = var_export($source, true);
        $path = self::MU_DIRECTORY . '/joos-modules-second.php';

        return "file_put_contents('{$path}', {$literal});\nchmod('{$path}', 0644);\njoos_result([]);";
    }

    private static function removeMustUsePlugin(string $name): string
    {
        return "@unlink('" . self::MU_DIRECTORY . "/{$name}');\njoos_result([]);";
    }

    private static function removeModules(): string
    {
        $directory = self::MODULE_DIRECTORY;

        return "foreach (glob('{$directory}/*') ?: [] as \$file) { unlink(\$file); }\n"
            . "@rmdir('{$directory}');\n@unlink('" . self::MU_DIRECTORY . "/joos-modules-primary.php');\n"
            . "@unlink('" . self::MU_DIRECTORY . "/joos-modules-second.php');\njoos_result([]);";
    }

    private static function collect(): string
    {
        return self::autoload() . <<<'PHP'
        $hook = new \JOOservices\Core\Adapter\WordPress\Module\WordPressModuleHook();
        $registry = $hook->collect();
        $validator = new \JOOservices\Core\Module\ModuleRegistryValidator(
            new \JOOservices\Core\Capability\Registry\CapabilityRegistry(),
            \JOOservices\Core\Module\CoreVersion::fromPluginHeader(
                '/var/www/html/wp-content/plugins/jooservices-core/jooservices-core.php',
            ),
            \JOOservices\Core\Module\ClaimLedger::core(),
        );

        joos_result([
            'keys' => $registry->keys(),
            'validated' => array_map(static fn ($manifest) => $manifest->key, $validator->validate($registry)),
            'fired' => did_action('joos_core/register_modules'),
        ]);
        PHP;
    }

    private static function collectCatchingRefusal(): string
    {
        return self::autoload() . <<<'PHP'
        try {
            (new \JOOservices\Core\Adapter\WordPress\Module\WordPressModuleHook())->collect();
        } catch (\JOOservices\Core\Module\ModuleRegistryException $exception) {
            joos_result(['code' => $exception->errorCode(), 'message' => $exception->getMessage()]);
            return;
        }

        joos_result(['code' => 'none', 'message' => 'the duplicate was not refused']);
        PHP;
    }

    private static function collectThenTryToAdd(): string
    {
        return self::autoload() . <<<'PHP'
        $registry = (new \JOOservices\Core\Adapter\WordPress\Module\WordPressModuleHook())->collect();
        $kept = $GLOBALS['joos_kept_registrar'] ?? null;

        if (!$kept instanceof \JOOservices\Core\Module\ModuleRegistrar) {
            throw new RuntimeException('The primary plugin did not keep its registrar.');
        }

        try {
            $kept->register('late', '/x.json');
        } catch (\JOOservices\Core\Module\ModuleRegistryException $exception) {
            joos_result([
                'code' => $exception->errorCode(),
                'message' => $exception->getMessage(),
                'keys' => $registry->keys(),
            ]);
            return;
        }

        joos_result(['code' => 'none', 'message' => 'the late registration was accepted', 'keys' => $registry->keys()]);
        PHP;
    }

    private static function collectTwice(): string
    {
        return self::autoload() . <<<'PHP'
        (new \JOOservices\Core\Adapter\WordPress\Module\WordPressModuleHook())->collect();

        try {
            (new \JOOservices\Core\Adapter\WordPress\Module\WordPressModuleHook())->collect();
        } catch (\JOOservices\Core\Module\ModuleRegistryException $exception) {
            joos_result(['code' => $exception->errorCode(), 'fired' => did_action('joos_core/register_modules')]);
            return;
        }

        joos_result(['code' => 'none', 'fired' => did_action('joos_core/register_modules')]);
        PHP;
    }
}
