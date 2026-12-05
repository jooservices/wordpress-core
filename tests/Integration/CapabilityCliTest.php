<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A generated wp joos core command, run in the disposable site, agrees with the same
 * capability dispatched directly: the body on success, and the problem code and catalogue
 * status on failure.
 */
final class CapabilityCliTest extends TestCase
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

    public function testTheCommandAgreesWithADirectDispatch(): void
    {
        $result = Site::evaluate(self::runCommand());

        self::assertFalse($result['wpCliWasPresent']);
        self::assertSame(
            [
                [
                    'name' => 'joos core cli.echo@v1',
                    'synopsis' => '--name=<name> [--age=<age>] [--address=<address>] [--format=<format>]',
                ],
            ],
            $result['commands'],
        );
        self::assertSame($result['directBody'], $result['successBody']);
        self::assertSame(0, $result['successExit']);
        self::assertNull($result['successProblem']);
        $successBody = self::arrayValue($result['successBody']);
        $echo = self::arrayValue($successBody['echo']);
        self::assertSame('Hello Ada', $successBody['message']);
        self::assertSame(36, $echo['age']);
        self::assertSame(['city' => 'Hanoi'], $echo['address']);
        $tableOutput = self::stringValue($result['tableOutput']);
        self::assertStringContainsString('Hello Ada', $tableOutput);
        self::assertStringNotContainsString('"message"', $tableOutput);
        self::assertSame(0, $result['tableExit']);
        self::assertSame($result['directProblem'], $result['invalidProblem']);
        self::assertSame('joos.validation_failed', $result['invalidProblem']);
        self::assertSame($result['directPaths'], $result['invalidPaths']);
        self::assertSame(['/age'], $result['invalidPaths']);
        self::assertSame($result['catalogueStatus'], $result['invalidExit']);
        self::assertSame(422, $result['invalidExit']);
        $invalidOutput = self::stringValue($result['invalidOutput']);
        self::assertSame($invalidOutput, $result['renderedProblem']);
        self::assertStringContainsString('joos.validation_failed', $invalidOutput);
        self::assertSame([$result['invalidExit']], $result['halts']);
    }

    /**
     * @return array<mixed>
     */
    private static function arrayValue(mixed $value): array
    {
        if (!is_array($value)) {
            throw new RuntimeException('Expected a JSON object from the disposable site.');
        }

        return $value;
    }

    private static function stringValue(mixed $value): string
    {
        if (!is_string($value)) {
            throw new RuntimeException('Expected text from the disposable site.');
        }

        return $value;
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

    private static function runCommand(): string
    {
        return <<<'PHP'
        use JOOservices\Core\Adapter\WordPress\Cli\Capability\CapabilityCliRegistrar;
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
        use JOOservices\Core\Capability\Schema\SchemaLoader;
        use JOOservices\Core\Container\NotFoundException;
        use JOOservices\Core\Error\Catalogue;
        use JOOservices\Core\Error\ProblemException;
        use JOOservices\Core\Http\Problem\ProblemRenderer;
        use JOOservices\Core\Kernel\Kernel;
        use Psr\Container\ContainerInterface;

        $directory = '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp100';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the disposable capability schema directory.');
        }
        $input = [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
                'age' => ['type' => 'integer'],
                'address' => [
                    'type' => 'object',
                    'properties' => ['city' => ['type' => 'string']],
                    'required' => ['city'],
                    'additionalProperties' => false,
                ],
            ],
            'required' => ['name'],
            'additionalProperties' => false,
        ];
        $written = file_put_contents($directory . '/input.json', json_encode($input, JSON_THROW_ON_ERROR));
        $outputWritten = file_put_contents($directory . '/output.json', 'true');
        if ($written === false || $outputWritten === false) {
            throw new RuntimeException('Could not write the disposable capability schemas.');
        }

        $handler = new class implements CapabilityHandler {
            public function handle(mixed $input): mixed
            {
                $name = is_array($input) && is_string($input['name'] ?? null) ? $input['name'] : '';

                return ['message' => 'Hello ' . $name, 'echo' => $input];
            }
        };
        $handlers = new class($handler) implements ContainerInterface {
            public function __construct(private CapabilityHandler $handler)
            {
            }

            public function get(string $id): mixed
            {
                if (!$this->has($id)) {
                    throw NotFoundException::for($id);
                }

                return $this->handler;
            }

            public function has(string $id): bool
            {
                return $id === 'cli.echo';
            }
        };
        $contract = static function (string $key, bool $wpCli) : CapabilityContract {
            return new CapabilityContract(
                CapabilityKey::fromString($key),
                new CapabilityHandlerReference('cli.echo'),
                new SchemaReference('schemas/joowp100/input.json'),
                new SchemaReference('schemas/joowp100/output.json'),
                new PolicyRequirement('public'),
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(false, new AbilityExposure(false, false), $wpCli),
            );
        };
        $container = Kernel::container();
        $dispatcher = $container->get(CapabilityDispatcher::class);
        $registry = $container->get(CapabilityRegistry::class);
        $schemas = $container->get(SchemaLoader::class);
        $echo = $contract('cli.echo@v1', true);
        $hidden = $contract('cli.hidden@v1', false);
        $registry->register($echo, $handlers);
        $registry->register($hidden, $handlers);

        $wpCliWasPresent = class_exists('WP_CLI', false);
        CapabilityCliRegistrar::register([$echo, $hidden], $schemas, $dispatcher);

        // The class is created here, not declared above, so the registration that just
        // ran can be seen to do nothing while WP-CLI is absent. A declaration in this
        // file would already exist when the script starts.
        eval(<<<'CLASS'
        class WP_CLI
        {
            /** @var list<array{name: string, command: callable, synopsis: string}> */
            public static array $commands = [];

            /** @var list<string> */
            public static array $lines = [];

            /** @var list<int> */
            public static array $halts = [];

            /** @param array<mixed> $args */
            public static function add_command(string $name, callable $callable, array $args = []): void
            {
                $synopsis = $args['synopsis'] ?? '';
                self::$commands[] = [
                    'name' => $name,
                    'command' => $callable,
                    'synopsis' => is_string($synopsis) ? $synopsis : '',
                ];
            }

            public static function line(string $message): void
            {
                self::$lines[] = $message;
            }

            public static function halt(int $code): void
            {
                self::$halts[] = $code;
            }
        }
        CLASS);

        CapabilityCliRegistrar::register([$echo, $hidden], $schemas, $dispatcher);
        $commands = [];
        $echoCommand = null;
        foreach (WP_CLI::$commands as $command) {
            $commands[] = ['name' => $command['name'], 'synopsis' => $command['synopsis']];
            if ($command['name'] === 'joos core cli.echo@v1') {
                $echoCommand = $command['command'];
            }
        }
        if (!is_callable($echoCommand)) {
            throw new RuntimeException('The CLI did not register joos core cli.echo@v1.');
        }

        $flags = ['name' => 'Ada', 'age' => '36', 'address' => '{"city":"Hanoi"}'];
        $success = $echoCommand([], $flags + ['format' => 'json']);
        $table = $echoCommand([], $flags);
        $invalid = $echoCommand([], ['name' => 'Ada', 'age' => 'nope']);
        $direct = $dispatcher->dispatch($echo->key, ['name' => 'Ada', 'age' => 36, 'address' => ['city' => 'Hanoi']]);
        $directInvalid = $dispatcher->dispatch($echo->key, ['name' => 'Ada', 'age' => 'nope']);
        $rendered = (new ProblemRenderer())->render(
            new ProblemException((string) $directInvalid->problemCode, $directInvalid->fieldErrors),
            'wp joos core cli.echo@v1',
        );

        joos_result([
            'wpCliWasPresent' => $wpCliWasPresent,
            'commands' => $commands,
            'successExit' => $success->exitCode,
            'successProblem' => $success->problemCode,
            'successBody' => $success->body,
            'tableOutput' => $table->output,
            'tableExit' => $table->exitCode,
            'directBody' => $direct->body,
            'invalidExit' => $invalid->exitCode,
            'invalidProblem' => $invalid->problemCode,
            'invalidOutput' => $invalid->output,
            'invalidPaths' => is_array($decoded = json_decode($invalid->output, true))
                ? array_map(static fn ($error) => $error['path'], $decoded['errors'] ?? [])
                : [],
            'directProblem' => $directInvalid->problemCode,
            'directPaths' => array_map(static fn ($error) => $error->path(), $directInvalid->fieldErrors),
            'catalogueStatus' => Catalogue::entry((string) $directInvalid->problemCode)['status'],
            'renderedProblem' => $rendered->toJson(),
            'halts' => WP_CLI::$halts,
        ]);
        PHP;
    }

    private static function removeSchemas(): string
    {
        return <<<'PHP'
        $directory = '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp100';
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
