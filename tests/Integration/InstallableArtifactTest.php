<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The artifact Core actually ships: build/vendor-prefixed, installed as a plugin
 * on the disposable WordPress, activated, and then observed in a fresh process on
 * that site. The plugin's entry loads the tree's standalone autoload.php, so the
 * kernel booting and a capability resolving prove the emitted plugin works — not
 * that a library loaded directly from the tree works.
 */
final class InstallableArtifactTest extends TestCase
{
    private const PROBE = <<<'PHP'
        $data = get_plugin_data(WP_PLUGIN_DIR . '/jooservices-core/jooservices-core.php', false, false);

        // The handler is resolved from the container the registry is given, which is how a
        // capability declares what performs it since JOOWP-172. Both are defined here
        // rather than in a fixture file, because only the emitted artifact is installed on
        // the site and a fixture of this repository would not be there to load.
        $handler = new class () implements \JOOservices\Core\Capability\Contract\CapabilityHandler {
            public function handle(mixed $input): mixed
            {
                return $input;
            }
        };
        $handlers = new class ($handler) implements \Psr\Container\ContainerInterface {
            public function __construct(private object $handler)
            {
            }

            public function get(string $id): mixed
            {
                if ($id !== 'install.handler') {
                    throw new \JOOservices\Core\Container\NotFoundException('No service ' . $id . '.');
                }

                return $this->handler;
            }

            public function has(string $id): bool
            {
                return $id === 'install.handler';
            }
        };
        $registry = new \JOOservices\Core\Capability\Registry\CapabilityRegistry();
        $registry->register(new \JOOservices\Core\Capability\Contract\CapabilityContract(
            \JOOservices\Core\Capability\Contract\CapabilityKey::fromString('install.answer@v1'),
            new \JOOservices\Core\Capability\Contract\CapabilityHandlerReference('install.handler'),
            new \JOOservices\Core\Capability\Contract\SchemaReference('input.json'),
            new \JOOservices\Core\Capability\Contract\SchemaReference('output.json'),
            new \JOOservices\Core\Capability\Contract\PolicyRequirement('install.read'),
            \JOOservices\Core\Capability\Contract\SideEffectClass::PURE,
            \JOOservices\Core\Capability\Contract\TransactionMode::NONE,
            \JOOservices\Core\Capability\Contract\IdempotencyRule::IDEMPOTENT,
            new \JOOservices\Core\Capability\Contract\ExposureFlags(
                false,
                new \JOOservices\Core\Capability\Contract\AbilityExposure(false, false),
                false,
            ),
        ), $handlers);
        $resolved = $registry->resolve(
            \JOOservices\Core\Capability\Contract\CapabilityKey::fromString('install.answer@v1'),
        );

        $kernelFile = (new ReflectionClass(\JOOservices\Core\Kernel\Kernel::class))->getFileName();

        joos_result([
            'active' => is_plugin_active(JOOS_PLUGIN),
            'booted' => \JOOservices\Core\Kernel\Kernel::booted(),
            'name' => $data['Name'] ?? '',
            'version' => $data['Version'] ?? '',
            'text_domain' => $data['TextDomain'] ?? '',
            'resolved_key' => $resolved->key->toString(),
            'kernel_file' => $kernelFile === false ? '' : $kernelFile,
            'composer_autoload_present' => is_file(WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php'),
        ]);
        PHP;

    /** @var array<string, mixed> */
    private static array $result = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::build();
        Site::requireRunning();
        Site::installArtifact();
        Site::activatePlugin();
        self::$result = Site::evaluate(self::PROBE);
    }

    public static function tearDownAfterClass(): void
    {
        Site::deactivatePlugin();
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testTheEmittedPluginIsActive(): void
    {
        self::assertTrue(self::$result['active']);
    }

    public function testActivatingBootsTheKernelInsideWordPress(): void
    {
        self::assertTrue(self::$result['booted']);
    }

    public function testACapabilityResolvesThroughTheInstalledPlugin(): void
    {
        self::assertSame('install.answer@v1', self::$result['resolved_key']);
    }

    public function testTheKernelClassCameFromTheInstalledArtifact(): void
    {
        self::assertIsString(self::$result['kernel_file']);
        self::assertStringContainsString(
            '/wp-content/plugins/jooservices-core/src/Kernel/Kernel.php',
            self::$result['kernel_file'],
        );
    }

    public function testThePluginHeaderIsUnchanged(): void
    {
        self::assertSame('JOOservices WordPress Core', self::$result['name']);
        self::assertSame('0.1.0', self::$result['version']);
        self::assertSame('jooservices-core', self::$result['text_domain']);
    }

    public function testTheInstalledArtifactShipsNoComposerAutoloader(): void
    {
        self::assertFalse(self::$result['composer_autoload_present']);
    }

    private static function build(): void
    {
        $command = [PHP_BINARY, dirname(__DIR__, 2) . '/tools/vendor-prefix'];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Could not start the vendor-prefix build.');
        }

        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        if (proc_close($process) !== 0) {
            throw new RuntimeException("The vendor-prefix build failed.\n" . $output);
        }
    }
}
