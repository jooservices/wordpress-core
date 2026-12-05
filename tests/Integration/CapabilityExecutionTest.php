<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The dispatcher obtained from the booted Core container validates both boundaries and runs
 * a WordPress-independent handler on the disposable site.
 */
final class CapabilityExecutionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        Site::evaluate(self::activatePlugin());
    }

    public static function tearDownAfterClass(): void
    {
        Site::evaluate(self::removeSchemas());
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testTheKernelDispatcherValidatesInputExecutesAndRejectsInvalidOutput(): void
    {
        $result = Site::evaluate(self::dispatchCapabilities());

        self::assertSame('JOOservices\\Core\\Capability\\Pipeline\\CapabilityDispatcher', $result['dispatcher']);
        self::assertSame(['message' => 'Hello Ada'], $result['successBody']);
        self::assertNull($result['successProblem']);
        self::assertSame('joos.validation_failed', $result['inputProblem']);
        self::assertSame(['/name'], $result['inputPaths']);
        self::assertSame('joos.internal', $result['outputProblem']);
        self::assertNull($result['outputBody']);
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

    private static function dispatchCapabilities(): string
    {
        return <<<'PHP'
        use JOOservices\Core\Capability\Contract\AbilityExposure;
        use JOOservices\Core\Capability\Contract\CapabilityContract;
        use JOOservices\Core\Capability\Contract\CapabilityHandler;
        use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
        use JOOservices\Core\Capability\Contract\CapabilityKey;
        use JOOservices\Core\Capability\Contract\ExposureFlags;
        use JOOservices\Core\Capability\Contract\IdempotencyRule;
        use JOOservices\Core\Capability\Contract\PolicyRequirement;
        use JOOservices\Core\Capability\Contract\SchemaReference;
        use JOOservices\Core\Capability\Contract\SideEffectClass;
        use JOOservices\Core\Capability\Contract\TransactionMode;
        use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
        use JOOservices\Core\Capability\Registry\CapabilityRegistry;
        use JOOservices\Core\Container\NotFoundException;
        use JOOservices\Core\Kernel\Kernel;
        use Psr\Container\ContainerInterface;

        $schemaDirectory = '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp172';
        if (!is_dir($schemaDirectory) && !mkdir($schemaDirectory, 0775, true) && !is_dir($schemaDirectory)) {
            throw new RuntimeException('Could not create the disposable capability schema directory.');
        }
        $inputSchema = [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
                'mode' => ['type' => 'string'],
            ],
            'required' => ['name'],
            'additionalProperties' => false,
        ];
        $outputSchema = [
            'type' => 'object',
            'properties' => ['message' => ['type' => 'string']],
            'required' => ['message'],
            'additionalProperties' => false,
        ];
        $inputWritten = file_put_contents(
            $schemaDirectory . '/input.json',
            json_encode($inputSchema, JSON_THROW_ON_ERROR),
        );
        $outputWritten = file_put_contents(
            $schemaDirectory . '/output.json',
            json_encode($outputSchema, JSON_THROW_ON_ERROR),
        );
        if ($inputWritten === false || $outputWritten === false) {
            throw new RuntimeException('Could not write the disposable capability schemas.');
        }

        $handlers = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                if (!$this->has($id)) {
                    throw NotFoundException::for($id);
                }

                return new class implements CapabilityHandler {
                    public function handle(mixed $input): mixed
                    {
                        if (is_array($input) && ($input['mode'] ?? null) === 'bad-output') {
                            return ['unexpected' => true];
                        }

                        $name = is_array($input) && is_string($input['name'] ?? null) ? $input['name'] : '';

                        return ['message' => 'Hello ' . $name];
                    }
                };
            }

            public function has(string $id): bool
            {
                return $id === 'integration.greeting.handler';
            }
        };
        $container = Kernel::container();
        $dispatcher = $container->get(CapabilityDispatcher::class);
        $registry = $container->get(CapabilityRegistry::class);
        $contract = new CapabilityContract(
            CapabilityKey::fromString('integration.greeting@v1'),
            new CapabilityHandlerReference('integration.greeting.handler'),
            new SchemaReference('schemas/joowp172/input.json'),
            new SchemaReference('schemas/joowp172/output.json'),
            new PolicyRequirement('public'),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(false, new AbilityExposure(false, false), false),
        );
        $registry->register($contract, $handlers);
        $key = $contract->key;
        $success = $dispatcher->dispatch($key, ['name' => 'Ada']);
        $invalidInput = $dispatcher->dispatch($key, ['name' => false]);
        $invalidOutput = $dispatcher->dispatch($key, ['name' => 'Ada', 'mode' => 'bad-output']);

        joos_result([
            'dispatcher' => $dispatcher::class,
            'successBody' => $success->body,
            'successProblem' => $success->problemCode,
            'inputProblem' => $invalidInput->problemCode,
            'inputPaths' => array_map(static fn ($error): string => $error->path(), $invalidInput->fieldErrors),
            'outputProblem' => $invalidOutput->problemCode,
            'outputBody' => $invalidOutput->body,
        ]);
        PHP;
    }

    private static function removeSchemas(): string
    {
        return <<<'PHP'
        $directory = '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp172';
        foreach (['input.json', 'output.json'] as $file) {
            $path = $directory . '/' . $file;
            if (is_file($path) && !unlink($path)) {
                throw new RuntimeException('Could not remove a disposable capability schema.');
            }
        }
        if (is_dir($directory) && !rmdir($directory)) {
            throw new RuntimeException('Could not remove the disposable capability schema directory.');
        }
        if (is_dir(dirname($directory)) && (scandir(dirname($directory)) ?: []) === ['.', '..']) {
            rmdir(dirname($directory));
        }
        joos_result([]);
        PHP;
    }
}
