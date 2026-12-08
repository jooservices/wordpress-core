<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use JOOservices\Core\Container\ContainerHash;
use JOOservices\Core\Container\DeclaredModules;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Proves the container hash on a disposable WordPress. A real plugin registers one module.
 * The hash is recorded, the plugin is activated, and the next request must hash differently
 * and resolve the module's service. Warming compiles that set; deactivating drops it again.
 */
final class ContainerHashOnModuleChangeTest extends TestCase
{
    private const CORE_DIR = '/var/www/html/wp-content/plugins/jooservices-core';

    private const SAMPLE_DIR = '/var/www/html/wp-content/plugins/joos-sample-module';

    private const SAMPLE_PLUGIN = 'joos-sample-module/joos-sample-module.php';

    /** @var list<array{name: string, version: string}> */
    private static array $modules = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        $modules = DeclaredModules::read(dirname(__DIR__, 2) . '/joos-modules.json');

        if ($modules === null) {
            throw new RuntimeException('joos-modules.json could not be read.');
        }

        self::$modules = $modules;

        try {
            Site::evaluate(self::installManifest());
            Site::activatePlugin();
            Site::evaluate(self::installSamplePlugin());
        } catch (Throwable $failure) {
            Site::evaluate(self::removeSamplePlugin());
            Site::uninstall();

            throw $failure;
        }
    }

    public static function tearDownAfterClass(): void
    {
        try {
            Site::evaluate(self::removeSamplePlugin());
        } finally {
            Site::uninstall();
            parent::tearDownAfterClass();
        }
    }

    /**
     * @return array{manifest: string, active: string}
     */
    public function testActivatingAModuleChangesTheHashAndResolvesItsService(): array
    {
        $manifest = ContainerHash::compute(self::$modules);
        $before = $this->probe();
        self::assertSame($manifest, $before['hash']);
        self::assertSame([], $before['identities']);
        self::assertFalse($before['hasSample']);

        $warmed = Site::evaluate(self::warm());
        self::assertSame($manifest, $warmed['hash']);
        self::assertSame(['hash ' . $manifest], $warmed['lines']);
        self::assertSame(['container-' . $manifest . '.php'], $warmed['files']);

        $compiled = $this->probe();
        self::assertSame($manifest, $compiled['hash']);
        self::assertTrue($compiled['compiled']);
        self::assertFalse($compiled['hasSample']);

        $activated = Site::evaluate(self::activateSample());
        self::assertTrue($activated['active']);

        $active = ContainerHash::compute(self::$modules, [['key' => 'sample', 'version' => '1.4.0']]);
        $after = $this->probe();
        self::assertSame($active, $after['hash']);
        self::assertNotSame($manifest, $after['hash']);
        self::assertFalse($after['compiled']);
        self::assertSame([['key' => 'sample', 'version' => '1.4.0']], $after['identities']);
        self::assertTrue($after['hasSample']);
        self::assertSame('sample-module', $after['marker']);

        return ['manifest' => $manifest, 'active' => $active];
    }

    /**
     * @param array{manifest: string, active: string} $hashes
     * @return array{manifest: string, active: string}
     */
    #[Depends('testActivatingAModuleChangesTheHashAndResolvesItsService')]
    public function testContainerWarmRegeneratesTheArtifactUnderTheNewHash(array $hashes): array
    {
        $warmed = Site::evaluate(self::warm());

        self::assertSame($hashes['active'], $warmed['hash']);
        self::assertSame(['hash ' . $hashes['active']], $warmed['lines']);
        self::assertSame(['container-' . $hashes['active'] . '.php'], $warmed['files']);
        self::assertNotContains('container-' . $hashes['manifest'] . '.php', $warmed['files']);

        $loaded = $this->probe();
        self::assertSame($hashes['active'], $loaded['hash']);
        self::assertTrue($loaded['compiled']);
        self::assertSame('sample-module', $loaded['marker']);

        return $hashes;
    }

    /**
     * @param array{manifest: string, active: string} $hashes
     */
    #[Depends('testContainerWarmRegeneratesTheArtifactUnderTheNewHash')]
    public function testDeactivatingAModuleChangesTheHashAndDropsItsService(array $hashes): void
    {
        $deactivated = Site::evaluate(self::deactivateSample());
        self::assertFalse($deactivated['active']);

        $after = $this->probe();
        self::assertSame($hashes['manifest'], $after['hash']);
        self::assertNotSame($hashes['active'], $after['hash']);
        self::assertFalse($after['compiled']);
        self::assertSame([], $after['identities']);
        self::assertFalse($after['hasSample']);
    }

    /**
     * @return array{
     *     hash: string,
     *     compiled: bool,
     *     identities: list<array{key: string, version: string}>,
     *     hasSample: bool,
     *     marker: ?string
     * }
     */
    private function probe(): array
    {
        $seen = Site::evaluate(self::probeScript());
        $hash = $seen['hash'] ?? null;
        $compiled = $seen['compiled'] ?? null;
        $identities = $seen['identities'] ?? null;
        $hasSample = $seen['hasSample'] ?? null;
        $marker = $seen['marker'] ?? null;

        if (!is_string($hash) || !is_bool($compiled) || !is_array($identities) || !is_bool($hasSample)) {
            throw new RuntimeException('The probe did not return the container hash.');
        }

        if ($marker !== null && !is_string($marker)) {
            throw new RuntimeException('The probe returned a marker that is not a string.');
        }

        $parsed = [];

        foreach ($identities as $identity) {
            $key = is_array($identity) ? ($identity['key'] ?? null) : null;
            $version = is_array($identity) ? ($identity['version'] ?? null) : null;

            if (!is_string($key) || !is_string($version)) {
                throw new RuntimeException('The probe returned an identity that is not a key and a version.');
            }

            $parsed[] = ['key' => $key, 'version' => $version];
        }

        return [
            'hash' => $hash,
            'compiled' => $compiled,
            'identities' => $parsed,
            'hasSample' => $hasSample,
            'marker' => $marker,
        ];
    }

    private static function installManifest(): string
    {
        $manifest = file_get_contents(dirname(__DIR__, 2) . '/joos-modules.json');

        if (!is_string($manifest)) {
            throw new RuntimeException('joos-modules.json could not be read.');
        }

        $path = var_export(self::CORE_DIR . '/joos-modules.json', true);

        return 'if (file_put_contents(' . $path . ', ' . var_export($manifest, true) . ') === false) {'
            . ' fwrite(STDERR, "could not write the module manifest\n"); exit(1); } joos_result([]);';
    }

    private static function installSamplePlugin(): string
    {
        $files = var_export([
            'joos-sample-module.php' => <<<'PHP'
            <?php
            /**
             * Plugin Name: JOOS Sample Module
             * Version: 1.4.0
             */

            declare(strict_types=1);

            require_once __DIR__ . '/SampleService.php';

            add_action('joos_core/register_modules', static function ($registrar): void {
                $registrar->register('sample', __DIR__ . '/joos-module.json');
            });
            PHP,
            'SampleService.php' => <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace JOOservices\SampleModule;

            final class SampleService
            {
                public function marker(): string
                {
                    return 'sample-module';
                }
            }
            PHP,
            'joos-services.php' => <<<'PHP'
            <?php

            declare(strict_types=1);

            use JOOservices\Core\Container\ServiceDefinition;
            use JOOservices\SampleModule\SampleService;

            return [
                new ServiceDefinition(SampleService::class, SampleService::class),
            ];
            PHP,
        ], true);
        $directory = var_export(self::SAMPLE_DIR, true);
        $plugin = var_export(self::CORE_DIR . '/jooservices-core.php', true);
        $autoload = var_export(self::CORE_DIR . '/vendor/autoload.php', true);

        return <<<PHP
        require_once {$autoload};
        \$dir = {$directory};
        if (!is_dir(\$dir) && !mkdir(\$dir, 0777, true) && !is_dir(\$dir)) {
            fwrite(STDERR, "could not create the sample plugin\\n");
            exit(1);
        }
        \$files = {$files};
        foreach (\$files as \$name => \$contents) {
            if (!is_string(\$name) || !is_string(\$contents)) {
                fwrite(STDERR, "could not write the sample plugin\\n");
                exit(1);
            }
            if (file_put_contents(\$dir . '/' . \$name, \$contents) === false) {
                fwrite(STDERR, "could not write the sample plugin\\n");
                exit(1);
            }
        }
        \$version = \JOOservices\Core\Module\SemVer::parse(
            \JOOservices\Core\Module\CoreVersion::fromPluginHeader({$plugin})
        );
        \$manifest = [
            'key' => 'sample',
            'version' => '1.4.0',
            'core' => '^' . \$version->major . '.' . \$version->minor,
            'requires' => ['php' => '^8.3'],
            'owns' => ['tables' => ['joos_sample_widgets']],
            'capabilities' => [],
        ];
        if (file_put_contents(\$dir . '/joos-module.json', json_encode(\$manifest, JSON_THROW_ON_ERROR)) === false) {
            fwrite(STDERR, "could not write the sample manifest\\n");
            exit(1);
        }
        joos_result(['core' => \$manifest['core']]);
        PHP;
    }

    private static function activateSample(): string
    {
        $plugin = var_export(self::SAMPLE_PLUGIN, true);

        return <<<PHP
        if (!is_plugin_active({$plugin})) {
            \$activated = activate_plugin({$plugin});
            if (is_wp_error(\$activated)) {
                fwrite(STDERR, \$activated->get_error_message() . PHP_EOL);
                exit(1);
            }
        }
        joos_result(['active' => is_plugin_active({$plugin})]);
        PHP;
    }

    private static function deactivateSample(): string
    {
        $plugin = var_export(self::SAMPLE_PLUGIN, true);

        return "deactivate_plugins({$plugin}); joos_result(['active' => is_plugin_active({$plugin})]);";
    }

    private static function warm(): string
    {
        $build = var_export(self::CORE_DIR . '/build', true);

        return <<<PHP
        \$result = \JOOservices\Core\Adapter\WordPress\Cli\WpCliRegistrar::warm();
        \$files = [];
        foreach (glob({$build} . '/container-*.php') ?: [] as \$file) {
            if (is_string(\$file) && is_file(\$file)) {
                \$files[] = basename(\$file);
            }
        }
        sort(\$files);
        \$lines = [];
        foreach (\$result->lines() as \$line) {
            \$lines[] = \$line->text();
        }
        joos_result(['hash' => \$result->hash(), 'lines' => \$lines, 'files' => \$files]);
        PHP;
    }

    private static function probeScript(): string
    {
        $root = var_export(self::CORE_DIR, true);

        return <<<PHP
        \$root = {$root};
        \$modules = \JOOservices\Core\Container\DeclaredModules::read(\$root . '/joos-modules.json');
        if (\$modules === null) {
            fwrite(STDERR, "the module manifest could not be read\\n");
            exit(1);
        }
        \$identities = \JOOservices\Core\Module\ActiveModuleSet::identities();
        \$container = \JOOservices\Core\Kernel\Kernel::container();
        \$id = \JOOservices\SampleModule\SampleService::class;
        \$marker = null;
        if (\$container->has(\$id)) {
            \$service = \$container->get(\$id);
            \$marker = \$service instanceof \JOOservices\SampleModule\SampleService ? \$service->marker() : null;
        }
        joos_result([
            'hash' => \JOOservices\Core\Container\ContainerHash::compute(\$modules, \$identities),
            'compiled' => \JOOservices\Core\Kernel\Kernel::containerIsCompiled(),
            'identities' => \$identities,
            'hasSample' => \$container->has(\$id),
            'marker' => \$marker,
        ]);
        PHP;
    }

    private static function removeSamplePlugin(): string
    {
        $directory = var_export(self::SAMPLE_DIR, true);
        $plugin = var_export(self::SAMPLE_PLUGIN, true);
        $core = var_export(self::CORE_DIR, true);

        return <<<PHP
        if (function_exists('deactivate_plugins')) {
            deactivate_plugins({$plugin});
        }
        \$directory = {$directory};
        if (is_dir(\$directory)) {
            foreach (glob(\$directory . '/*') ?: [] as \$file) {
                if (is_file(\$file)) {
                    unlink(\$file);
                }
            }
            rmdir(\$directory);
        }
        \$core = {$core};
        if (is_file(\$core . '/joos-modules.json')) {
            unlink(\$core . '/joos-modules.json');
        }
        foreach (glob(\$core . '/build/container-*.php') ?: [] as \$artifact) {
            if (is_file(\$artifact)) {
                unlink(\$artifact);
            }
        }
        if (is_file(\$core . '/vendor/autoload.php')) {
            require_once \$core . '/vendor/autoload.php';
            global \$wpdb;
            if (\$wpdb instanceof wpdb) {
                \$table = \$wpdb->get_blog_prefix() . 'joos_module_state';
                \$found = \$wpdb->get_var(\$wpdb->prepare('SHOW TABLES LIKE %s', \$wpdb->esc_like(\$table)));
                if (is_string(\$found) && \$found !== '') {
                    \$states = new \JOOservices\Core\Persistence\Repository\ModuleStateRepository(
                        new \JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase(\$wpdb),
                        new \JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort(),
                    );
                    \$states->remove('sample');
                }
            }
        }
        joos_result([]);
        PHP;
    }
}
