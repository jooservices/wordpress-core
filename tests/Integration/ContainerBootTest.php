<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use JOOservices\Core\Container\ContainerCompiler;
use JOOservices\Core\Container\ContainerHash;
use JOOservices\Core\Container\CoreServiceGraph;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Proves that a real WordPress request boots from either the built artifact or fallback.
 */
final class ContainerBootTest extends TestCase
{
    private const PLUGIN_DIR = '/var/www/html/wp-content/plugins/jooservices-core';

    /** @var array<string, mixed> */
    private static array $compiled = [];

    /** @var array<string, mixed> */
    private static array $fallback = [];

    private static string $fixtureDirectory = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::installManifestAndArtifact();
        Site::evaluate(self::activatePlugin());
        self::$compiled = Site::evaluate(self::probeBoot());
        self::removeCompiledArtifact();
        self::$fallback = Site::evaluate(self::probeBoot());
    }

    public static function tearDownAfterClass(): void
    {
        self::removeCompiledArtifact();
        self::removeFixtureDirectory();
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testTheCompiledArtifactBootsAndServesACapability(): void
    {
        $admin = self::$compiled['admin'] ?? null;
        self::assertIsString($admin);
        self::assertTrue(self::$compiled['booted']);
        self::assertTrue(self::$compiled['compiled']);
        self::assertSame(self::$compiled['registryClass'], self::$fallback['registryClass']);
        self::assertSame(self::$compiled['rendererClass'], self::$fallback['rendererClass']);
        self::assertSame('kernel.boot@v1', self::$compiled['capability']);
        self::assertStringNotContainsString('container is not compiled', $admin);
    }

    public function testTheRuntimeFallbackBootsServesTheSameCapabilityAndWarnsAdmins(): void
    {
        $admin = self::$fallback['admin'] ?? null;
        self::assertIsString($admin);
        self::assertTrue(self::$fallback['booted']);
        self::assertFalse(self::$fallback['compiled']);
        self::assertSame('kernel.boot@v1', self::$fallback['capability']);
        self::assertStringContainsString('container is not compiled', $admin);
    }

    private static function installManifestAndArtifact(): void
    {
        $root = dirname(__DIR__, 2);
        self::$fixtureDirectory = sys_get_temp_dir() . '/joos-container-boot-' . bin2hex(random_bytes(6));
        mkdir(self::$fixtureDirectory);
        $build = self::$fixtureDirectory . '/build';
        mkdir($build);
        $modules = [['name' => 'core', 'version' => '0.1.0']];
        $hash = ContainerHash::compute($modules);
        $graph = CoreServiceGraph::definitions();
        $artifact = $build . '/container-' . $hash . '.php';
        $source = (new ContainerCompiler())->compile($graph['services'], $graph['aliases']);

        if (file_put_contents($artifact, $source) === false) {
            throw new RuntimeException('Could not write the compiled container fixture.');
        }

        $compose = self::compose(['exec', '-T', 'wordpress', 'mkdir', '-p', self::PLUGIN_DIR . '/build']);
        self::mustSucceed($compose);
        self::mustSucceed(self::compose([
            'cp',
            $root . '/joos-modules.json',
            'wordpress:' . self::PLUGIN_DIR . '/joos-modules.json',
        ]));
        self::mustSucceed(self::compose([
            'cp',
            $artifact,
            'wordpress:' . self::PLUGIN_DIR . '/build/' . basename($artifact),
        ]));
    }

    private static function removeCompiledArtifact(): void
    {
        if (self::$fixtureDirectory === '') {
            return;
        }

        $buildFiles = glob(self::$fixtureDirectory . '/build/container-*.php') ?: [];

        foreach ($buildFiles as $file) {
            self::compose([
                'exec', '-T', 'wordpress', 'rm', '-f', self::PLUGIN_DIR . '/build/' . basename($file),
            ]);
        }
    }

    private static function removeFixtureDirectory(): void
    {
        if (self::$fixtureDirectory === '') {
            return;
        }

        foreach (glob(self::$fixtureDirectory . '/build/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir(self::$fixtureDirectory . '/build')) {
            rmdir(self::$fixtureDirectory . '/build');
        }

        if (is_dir(self::$fixtureDirectory)) {
            rmdir(self::$fixtureDirectory);
        }
    }

    private static function activatePlugin(): string
    {
        return <<<'PHP'
        $active = get_option('active_plugins');
        $active = is_array($active) ? $active : [];

        if (!in_array('jooservices-core/jooservices-core.php', $active, true)) {
            $active[] = 'jooservices-core/jooservices-core.php';
            update_option('active_plugins', $active);
        }

        joos_result([]);
        PHP;
    }

    private static function probeBoot(): string
    {
        return <<<'PHP'
        $container = \JOOservices\Core\Kernel\Kernel::container();
        $registry = $container->get(\JOOservices\Core\Capability\Registry\CapabilityRegistry::class);
        $handler = new class implements \JOOservices\Core\Capability\Contract\CapabilityHandler {
            public function handle(mixed $input): mixed
            {
                return $input;
            }
        };
        $handlers = new class($handler) implements \Psr\Container\ContainerInterface {
            public function __construct(private object $handler)
            {
            }

            public function get(string $id): mixed
            {
                if (!$this->has($id)) {
                    throw new RuntimeException('Unknown integration handler.');
                }

                return $this->handler;
            }

            public function has(string $id): bool
            {
                return $id === 'kernel.integration.handler';
            }
        };
        $contract = new \JOOservices\Core\Capability\Contract\CapabilityContract(
            \JOOservices\Core\Capability\Contract\CapabilityKey::fromString('kernel.boot@v1'),
            new \JOOservices\Core\Capability\Contract\CapabilityHandlerReference('kernel.integration.handler'),
            new \JOOservices\Core\Capability\Contract\SchemaReference('kernel/input.json'),
            new \JOOservices\Core\Capability\Contract\SchemaReference('kernel/output.json'),
            new \JOOservices\Core\Capability\Contract\PolicyRequirement('kernel.read'),
            \JOOservices\Core\Capability\Contract\SideEffectClass::PURE,
            \JOOservices\Core\Capability\Contract\TransactionMode::NONE,
            \JOOservices\Core\Capability\Contract\IdempotencyRule::IDEMPOTENT,
            new \JOOservices\Core\Capability\Contract\ExposureFlags(
                false,
                new \JOOservices\Core\Capability\Contract\AbilityExposure(false, false),
                false,
            ),
        );
        $registry->register($contract, $handlers);
        $key = $contract->key;
        $admin = get_user_by('login', 'joos_core_admin');

        if (!$admin instanceof WP_User) {
            throw new RuntimeException('The disposable site has no joos_core_admin user.');
        }

        wp_set_current_user((int) $admin->ID);
        ob_start();
        do_action('admin_notices');
        $notice = (string) ob_get_clean();

        joos_result([
            'booted' => \JOOservices\Core\Kernel\Kernel::booted(),
            'compiled' => \JOOservices\Core\Kernel\Kernel::containerIsCompiled(),
            'registryClass' => $registry::class,
            'rendererClass' => $container->get(\JOOservices\Core\Http\Problem\ProblemRenderer::class)::class,
            'capability' => $registry->resolve($key)->key->toString(),
            'admin' => $notice,
        ]);
        PHP;
    }

    /**
     * @param list<string> $arguments
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private static function compose(array $arguments): array
    {
        $root = dirname(__DIR__, 2);
        $envFile = $root . '/.env.test';
        $project = self::environmentValue($envFile, 'WP_TEST_PROJECT');

        return self::execute(array_merge(
            [
                'docker', 'compose', '--project-name', $project, '--env-file', $envFile,
                '-f', $root . '/compose.test.yaml',
            ],
            $arguments,
        ));
    }

    /**
     * @param list<string> $command
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private static function execute(array $command): array
    {
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Could not start the disposable WordPress process.');
        }

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['exitCode' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /**
     * @param array{exitCode: int, stdout: string, stderr: string} $result
     */
    private static function mustSucceed(array $result): void
    {
        if ($result['exitCode'] !== 0) {
            throw new RuntimeException($result['stdout'] . $result['stderr']);
        }
    }

    private static function environmentValue(string $file, string $name): string
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);

        foreach ($lines === false ? [] : $lines as $line) {
            if (str_starts_with($line, $name . '=')) {
                return trim(substr($line, strlen($name) + 1), "\"'");
            }
        }

        throw new RuntimeException($name . ' is missing from the test environment file.');
    }
}
