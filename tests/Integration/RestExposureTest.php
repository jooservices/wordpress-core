<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-96 on a disposable WordPress: the namespace index and capability calls are
 * exercised over HTTP as an administrator, a subscriber and an anonymous visitor.
 */
final class RestExposureTest extends TestCase
{
    private const PLUGIN_DIR = '/var/www/html/wp-content/plugins/jooservices-core';

    private const SCHEMA_DIR = self::PLUGIN_DIR . '/schemas/joowp96';

    private const MU_PLUGIN = '/var/www/html/wp-content/mu-plugins/joos-rest-exposure.php';

    private const REPORT = '/wp-json/joos/v1/capabilities/joowp96/admin/report/v1';

    /** @var array{administrator: array{id: int, login: string, password: string}, subscriber: array{id: int, login: string, password: string}} */
    private static array $users;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$baseUrl = 'http://127.0.0.1:' . self::port();

        $run = bin2hex(random_bytes(4));
        /** @var array{administrator: array{id: int, login: string, password: string}, subscriber: array{id: int, login: string, password: string}} $users */
        $users = Site::evaluate(
            self::writeAssets() . "\$run = " . var_export($run, true) . ";\n" . <<<'PHP'
            add_filter('wp_is_application_passwords_available', '__return_true');
            $active = get_option('active_plugins');
            $active = is_array($active) ? $active : [];
            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }
            $users = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos96-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $applicationPassword = WP_Application_Passwords::create_new_application_password(
                    $id,
                    ['name' => 'joos96-' . $run],
                );
                $users[$role] = ['id' => $id, 'login' => $login, 'password' => $applicationPassword[0]];
            }
            joos_result($users);
            PHP,
        );
        self::$users = $users;
    }

    public static function tearDownAfterClass(): void
    {
        Site::evaluate(<<<'PHP'
            foreach ([
                '/var/www/html/wp-content/mu-plugins/joos-rest-exposure.php',
                '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp96/report-input.json',
                '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp96/report-output.json',
                '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp96/object-output.json',
            ] as $file) {
                if (is_file($file) && !unlink($file)) {
                    throw new RuntimeException('Could not remove a JOOWP-96 integration fixture.');
                }
            }
            $schemaDirectory = '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp96';
            if (is_dir($schemaDirectory) && !rmdir($schemaDirectory)) {
                throw new RuntimeException('Could not remove the JOOWP-96 schema directory.');
            }
            $schemas = '/var/www/html/wp-content/plugins/jooservices-core/schemas';
            if (is_dir($schemas) && (scandir($schemas) ?: []) === ['.', '..'] && !rmdir($schemas)) {
                throw new RuntimeException('Could not remove the empty schema directory.');
            }
            require_once ABSPATH . 'wp-admin/includes/user.php';
            foreach (get_users(['search' => 'joos96-*', 'search_columns' => ['user_login']]) as $user) {
                wp_delete_user($user->ID);
            }
            joos_result([]);
            PHP);
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testTheRealNamespaceIndexContainsExposedRoutesAndTheirContractMethods(): void
    {
        $index = $this->get('/wp-json/joos/v1', 'administrator');

        self::assertSame(200, $index['status']);
        $routes = $index['body']['routes'] ?? [];
        self::assertIsArray($routes);
        $actual = [];

        foreach ($routes as $route => $definition) {
            if (
                !is_string($route)
                || !str_starts_with($route, '/joos/v1/capabilities/')
                || !is_array($definition)
            ) {
                continue;
            }

            $methods = $definition['methods'] ?? [];
            $actual[$route] = is_array($methods) ? $methods : [];
        }

        // settings.get@v1 is Core's own capability, registered by the boot on every
        // site; the three below are this test's.
        self::assertSame([
            '/joos/v1/capabilities/settings/get/v1' => ['GET'],
            '/joos/v1/capabilities/settings/set/v1' => ['POST'],
            '/joos/v1/capabilities/role/create/v1' => ['POST'],
            '/joos/v1/capabilities/role/get/v1' => ['GET'],
            '/joos/v1/capabilities/role/update/v1' => ['POST'],
            '/joos/v1/capabilities/role/delete/v1' => ['POST'],
            '/joos/v1/capabilities/schedule/list/v1' => ['GET'],
            '/joos/v1/capabilities/schedule/get/v1' => ['GET'],
            '/joos/v1/capabilities/joowp96/admin/report/v1' => ['GET'],
            '/joos/v1/capabilities/joowp96/site/update/v1' => ['POST'],
            '/joos/v1/capabilities/joowp96/external/sync/v1' => ['DELETE'],
        ], $actual);
        self::assertArrayNotHasKey('/joos/v1/capabilities/joowp96/hidden/v1', $routes);
    }

    public function testTheRouteRunsTheDispatcherForAllCallersAndRendersRefusals(): void
    {
        $administrator = $this->get(self::REPORT . '?scope=public', 'administrator');
        $subscriber = $this->get(self::REPORT . '?scope=public', 'subscriber');
        $anonymous = $this->get(self::REPORT . '?scope=public', null);

        self::assertSame(200, $administrator['status']);
        self::assertSame([['id' => 1], ['id' => 2]], $administrator['body']['data']);
        $administratorMeta = $administrator['body']['meta'] ?? null;
        self::assertIsArray($administratorMeta);
        $requestId = $administratorMeta['request_id'] ?? null;
        self::assertIsString($requestId);
        // The identifier is the dispatch's, which the audit record also holds, not a
        // uuid the transport makes for itself.
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $requestId);
        self::assertSame($requestId, $administrator['headers']['x-request-id']);
        $links = $administrator['body']['links'] ?? null;
        self::assertIsArray($links);
        self::assertSame(
            self::$baseUrl . self::REPORT,
            $links['self'] ?? null,
        );

        self::assertSame(403, $subscriber['status']);
        self::assertSame('joos.forbidden', $subscriber['body']['code']);
        self::assertSame('/joos/v1/capabilities/joowp96/admin/report/v1', $subscriber['body']['instance']);
        self::assertSame('application/problem+json', $subscriber['headers']['content-type']);
        $subscriberMeta = $subscriber['body']['meta'] ?? null;
        self::assertIsArray($subscriberMeta);
        self::assertArrayHasKey('request_id', $subscriberMeta);

        self::assertSame(401, $anonymous['status']);
        self::assertSame('joos.unauthenticated', $anonymous['body']['code']);
        self::assertSame('application/problem+json', $anonymous['headers']['content-type']);
    }

    public function testSchemaRefusalsPreserveTheCatalogueProblemAndFieldPointer(): void
    {
        $invalid = $this->get(self::REPORT . '?extra=value', 'administrator');

        self::assertSame(422, $invalid['status']);
        self::assertSame('joos.validation_failed', $invalid['body']['code']);
        self::assertSame('/joos/v1/capabilities/joowp96/admin/report/v1', $invalid['body']['instance']);
        $errors = $invalid['body']['errors'] ?? null;
        self::assertIsArray($errors);
        $firstError = $errors[0] ?? null;
        self::assertIsArray($firstError);
        self::assertSame('/extra', $firstError['path'] ?? null);
        self::assertSame('application/problem+json', $invalid['headers']['content-type']);
    }

    /** @return string */
    private static function writeAssets(): string
    {
        $schemas = [
            'report-input.json' => [
                'type' => 'object',
                'properties' => ['scope' => ['type' => 'string']],
                'additionalProperties' => false,
            ],
            'report-output.json' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => ['id' => ['type' => 'integer']],
                    'required' => ['id'],
                    'additionalProperties' => false,
                ],
            ],
            'object-output.json' => [
                'type' => 'object',
                'properties' => ['ok' => ['type' => 'boolean']],
                'required' => ['ok'],
                'additionalProperties' => false,
            ],
        ];
        $code = '$directory = ' . var_export(self::SCHEMA_DIR, true) . ";\n"
            . "if (!is_dir(\$directory) && !mkdir(\$directory, 0775, true)) {\n"
            . "    throw new RuntimeException('Could not create JOOWP-96 schemas.');\n}\n";

        foreach ($schemas as $file => $document) {
            $code .= 'if (file_put_contents($directory . ' . var_export('/' . $file, true) . ', '
                . var_export(json_encode($document, JSON_THROW_ON_ERROR), true)
                . ") === false) {\n    throw new RuntimeException('Could not write JOOWP-96 schemas.');\n}\n";
        }

        return $code . 'file_put_contents(' . var_export(self::MU_PLUGIN, true) . ', '
            . var_export(self::muPlugin(), true) . ");\n";
    }

    private static function muPlugin(): string
    {
        return <<<'PHP'
            <?php
            declare(strict_types=1);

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
            use JOOservices\Core\Capability\Registry\CapabilityRegistry;
            use JOOservices\Core\Container\NotFoundException;
            use JOOservices\Core\Kernel\Kernel;
            use Psr\Container\ContainerInterface;

            add_action('plugins_loaded', static function (): void {
                $registry = Kernel::container()->get(CapabilityRegistry::class);
                $handlers = new class implements ContainerInterface {
                    public function get(string $id): mixed
                    {
                        if (!$this->has($id)) {
                            throw NotFoundException::for($id);
                        }

                        return new class ($id) implements CapabilityHandler {
                            public function __construct(private readonly string $id)
                            {
                            }

                            public function handle(mixed $input): mixed
                            {
                                return $this->id === 'joowp96.report.handler'
                                    ? [['id' => 1], ['id' => 2]]
                                    : ['ok' => true];
                            }
                        };
                    }

                    public function has(string $id): bool
                    {
                        return in_array($id, [
                            'joowp96.report.handler',
                            'joowp96.update.handler',
                            'joowp96.sync.handler',
                            'joowp96.hidden.handler',
                        ], true);
                    }
                };
                $contract = static function (
                    string $key,
                    string $handler,
                    string $inputSchema,
                    string $outputSchema,
                    string $policy,
                    SideEffectClass $effect,
                    IdempotencyRule $idempotency,
                    bool $exposed,
                ): CapabilityContract {
                    return new CapabilityContract(
                        CapabilityKey::fromString($key),
                        new CapabilityHandlerReference($handler),
                        new SchemaReference('schemas/joowp96/' . $inputSchema),
                        new SchemaReference('schemas/joowp96/' . $outputSchema),
                        new PolicyRequirement($policy),
                        $effect,
                        TransactionMode::NONE,
                        $idempotency,
                        new ExposureFlags($exposed, new AbilityExposure(false, false), false),
                    );
                };
                foreach ([
                    $contract(
                        'joowp96.admin.report@v1', 'joowp96.report.handler', 'report-input.json',
                        'report-output.json', 'manage_options', SideEffectClass::PURE,
                        IdempotencyRule::IDEMPOTENT, true,
                    ),
                    $contract(
                        'joowp96.site.update@v1', 'joowp96.update.handler', 'report-input.json',
                        'object-output.json', 'manage_options', SideEffectClass::LOCAL_WRITE,
                        IdempotencyRule::IDEMPOTENT, true,
                    ),
                    $contract(
                        'joowp96.external.sync@v1', 'joowp96.sync.handler', 'report-input.json',
                        'object-output.json', 'manage_options', SideEffectClass::EXTERNAL,
                        IdempotencyRule::IDEMPOTENT, true,
                    ),
                    $contract(
                        'joowp96.hidden@v1', 'joowp96.hidden.handler', 'report-input.json',
                        'object-output.json', 'manage_options', SideEffectClass::PURE,
                        IdempotencyRule::IDEMPOTENT, false,
                    ),
                ] as $capability) {
                    $registry->register($capability, $handlers);
                }
            }, 1);
            PHP;
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function get(string $path, ?string $role): array
    {
        $headers = ['Accept: application/json, application/problem+json'];

        if ($role !== null) {
            $user = self::$users[$role];
            $headers[] = 'Authorization: Basic ' . base64_encode($user['login'] . ':' . $user['password']);
        }

        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
        ]]);
        $stream = fopen(self::$baseUrl . $path, 'r', false, $context);

        if ($stream === false) {
            throw new RuntimeException('The disposable site did not answer GET ' . $path . '.');
        }

        $raw = stream_get_contents($stream);
        $wrapper = stream_get_meta_data($stream)['wrapper_data'] ?? [];
        fclose($stream);
        $status = 0;
        $headers = [];

        foreach (is_array($wrapper) ? $wrapper : [] as $line) {
            if (!is_string($line)) {
                continue;
            }

            if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $matches) === 1) {
                $status = (int) $matches[1];
                continue;
            }

            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }

        $body = json_decode(is_string($raw) ? $raw : '', true);

        return ['status' => $status, 'headers' => $headers, 'body' => is_array($body) ? $body : []];
    }

    private static function port(): int
    {
        $fromEnvironment = getenv('WP_TEST_ENV_FILE');
        $envFile = is_string($fromEnvironment) && $fromEnvironment !== ''
            ? $fromEnvironment
            : dirname(__DIR__, 2) . '/.env.test';
        $lines = file($envFile, FILE_IGNORE_NEW_LINES);

        foreach ($lines === false ? [] : $lines as $line) {
            if (str_starts_with($line, 'WP_TEST_PORT=')) {
                return (int) trim(substr($line, strlen('WP_TEST_PORT=')), "\"'");
            }
        }

        throw new RuntimeException('WP_TEST_PORT is missing from the test environment file.');
    }
}
