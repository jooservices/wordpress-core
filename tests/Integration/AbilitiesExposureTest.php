<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-98 on a real WordPress: capabilities are registered as abilities and the real
 * abilities endpoint is queried over HTTP as a real administrator, a real subscriber and an
 * anonymous visitor, each with their own application password where they have one. Nothing
 * here reads the adapter's own list: every assertion is about what the endpoint answers.
 */
final class AbilitiesExposureTest extends TestCase
{
    private const PLUGIN_DIR = '/var/www/html/wp-content/plugins/jooservices-core';

    private const SCHEMA_DIR = self::PLUGIN_DIR . '/schemas/joowp98';

    private const MU_PLUGIN = '/var/www/html/wp-content/mu-plugins/joos-abilities-exposure.php';

    private const LIST = '/wp-json/wp-abilities/v1/abilities?per_page=100';

    private const ADMIN_ONLY = 'joos/joos98-admin-settings-v1';

    private const FOR_READERS = 'joos/joos98-greeting-v1';

    private static string $baseUrl = '';

    /** @var array{administrator: array{id: int, login: string, password: string}, subscriber: array{id: int, login: string, password: string}} */
    private static array $users;

    private static string $wordpressVersion = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$baseUrl = 'http://127.0.0.1:' . self::port();

        $run = bin2hex(random_bytes(4));
        /** @var array{users: array{administrator: array{id: int, login: string, password: string}, subscriber: array{id: int, login: string, password: string}}, version: string} $prepared */
        $prepared = Site::evaluate(
            self::writeSchemas() . self::writeMuPlugin() . "\n\$run = " . var_export($run, true) . ";\n" . <<<'PHP'
            $active = get_option('active_plugins');
            $active = is_array($active) ? $active : [];
            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }
            $out = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos98-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $created = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos98-' . $run]);
                $out[$role] = ['id' => $id, 'login' => $login, 'password' => $created[0]];
            }
            joos_result(['users' => $out, 'version' => get_bloginfo('version')]);
            PHP,
        );
        self::$users = $prepared['users'];
        self::$wordpressVersion = $prepared['version'];
    }

    public static function tearDownAfterClass(): void
    {
        Site::evaluate(<<<'PHP'
            foreach ([
                '/var/www/html/wp-content/mu-plugins/joos-abilities-exposure.php',
                '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp98/input.json',
                '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp98/output.json',
                '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp98/settings-input.json',
                '/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp98/settings-output.json',
            ] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            @rmdir('/var/www/html/wp-content/plugins/jooservices-core/schemas/joowp98');
            @rmdir('/var/www/html/wp-content/plugins/jooservices-core/schemas');
            require_once ABSPATH . 'wp-admin/includes/user.php';
            foreach (get_users(['search' => 'joos98-*', 'search_columns' => ['user_login']]) as $user) {
                wp_delete_user($user->ID);
            }
            joos_result([]);
            PHP);
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testTheWordPressUnderTestHasTheAbilitiesApi(): void
    {
        self::assertTrue(
            version_compare(self::$wordpressVersion, '6.9', '>='),
            'The disposable site runs WordPress ' . self::$wordpressVersion . ', which has no Abilities API.',
        );
    }

    public function testTheAdministratorSeesBothAbilitiesTheSubscriberSeesOnlyTheOneItMayUse(): void
    {
        $administrator = $this->get(self::LIST, 'administrator');
        $subscriber = $this->get(self::LIST, 'subscriber');

        self::assertSame(200, $administrator['status']);
        self::assertSame(200, $subscriber['status']);
        self::assertContains(self::ADMIN_ONLY, $this->names($administrator));
        self::assertContains(self::FOR_READERS, $this->names($administrator));
        self::assertNotContains(self::ADMIN_ONLY, $this->names($subscriber));
        self::assertContains(self::FOR_READERS, $this->names($subscriber));
    }

    public function testTheTotalsOfAPageFollowWhatTheCallerMaySee(): void
    {
        $administrator = $this->get(self::LIST, 'administrator');
        $subscriber = $this->get(self::LIST, 'subscriber');

        self::assertSame((string) count($this->names($administrator)), $administrator['headers']['x-wp-total']);
        self::assertSame((string) count($this->names($subscriber)), $subscriber['headers']['x-wp-total']);
        // Every Core capability needs a policy a subscriber does not hold, and this test
        // adds one of its own, so the subscriber's list is a strict subset of the
        // administrator's. The rule is what matters, not the number: a count would have
        // to be edited by every ticket that adds a capability, and such an edit says
        // nothing about whether the totals still follow what the caller may see.
        $forAdministrator = $this->names($administrator);
        $forSubscriber = $this->names($subscriber);

        self::assertNotSame([], $forSubscriber, 'A subscriber should still see the public abilities.');
        self::assertSame([], array_diff($forSubscriber, $forAdministrator));
        self::assertLessThan(count($forAdministrator), count($forSubscriber));
        self::assertContains(self::ADMIN_ONLY, $forAdministrator);
        self::assertNotContains(self::ADMIN_ONLY, $forSubscriber);
    }

    public function testAnAbilityThatIsEnabledButNotShownInRestAndOneThatIsDisabledAreNotListed(): void
    {
        $names = $this->names($this->get(self::LIST, 'administrator'));

        self::assertNotContains('joos/joos98-internal-v1', $names);
        self::assertNotContains('joos/joos98-off-v1', $names);
    }

    public function testTheSingleAbilityEndpointAnswersTheSubscriberAsIfItDidNotExist(): void
    {
        $administrator = $this->get('/wp-json/wp-abilities/v1/abilities/' . self::ADMIN_ONLY, 'administrator');
        $subscriber = $this->get('/wp-json/wp-abilities/v1/abilities/' . self::ADMIN_ONLY, 'subscriber');
        $missing = $this->get('/wp-json/wp-abilities/v1/abilities/joos/joos98-nothing-v1', 'subscriber');

        self::assertSame(200, $administrator['status']);
        self::assertSame(404, $subscriber['status']);
        self::assertSame($missing['status'], $subscriber['status']);
        self::assertSame($missing['body']['code'] ?? null, $subscriber['body']['code'] ?? null);
    }

    public function testAnAnonymousVisitorIsNotShownTheEndpoint(): void
    {
        $anonymous = $this->get(self::LIST, null);

        self::assertContains($anonymous['status'], [401, 403]);
        self::assertArrayNotHasKey(0, $anonymous['body']);
    }

    public function testEachAbilityCarriesItsDescriptionSchemasAndSideEffectAnnotation(): void
    {
        $response = $this->get('/wp-json/wp-abilities/v1/abilities/' . self::ADMIN_ONLY, 'administrator');
        $greeting = $this->get('/wp-json/wp-abilities/v1/abilities/' . self::FOR_READERS, 'administrator');

        $body = $response['body'];
        self::assertSame('Saves a site setting.', $body['description'] ?? null);
        self::assertSame('joos', $body['category'] ?? null);
        self::assertSame('object', self::at($body, 'input_schema', 'type'));
        self::assertSame(['key', 'value'], self::at($body, 'input_schema', 'required'));
        self::assertSame(['saved'], self::at($body, 'output_schema', 'required'));
        self::assertFalse(self::at($body, 'meta', 'annotations', 'readonly'));
        self::assertFalse(self::at($body, 'meta', 'annotations', 'destructive'));
        self::assertTrue(self::at($body, 'meta', 'annotations', 'idempotent'));
        self::assertTrue(self::at($body, 'meta', 'show_in_rest'));

        $read = $greeting['body'];
        self::assertSame(
            'Runs the joos98.greeting capability, version 1. It has no side effects.',
            $read['description'] ?? null,
        );
        self::assertSame(['greeting'], self::at($read, 'output_schema', 'required'));
        self::assertTrue(self::at($read, 'meta', 'annotations', 'readonly'));
    }

    public function testRunningAnAbilityGoesThroughTheCapabilityPipeline(): void
    {
        $greeting = $this->get(
            '/wp-json/wp-abilities/v1/abilities/' . self::FOR_READERS . '/run?input[name]=Ada',
            'subscriber',
        );
        $invalid = $this->get(
            '/wp-json/wp-abilities/v1/abilities/' . self::FOR_READERS . '/run?input[name]=Ada&input[extra]=1',
            'subscriber',
        );
        $saved = $this->send(
            'POST',
            '/wp-json/wp-abilities/v1/abilities/' . self::ADMIN_ONLY . '/run',
            'administrator',
            ['input' => ['key' => 'a', 'value' => 'b']],
        );
        $refused = $this->send(
            'POST',
            '/wp-json/wp-abilities/v1/abilities/' . self::ADMIN_ONLY . '/run',
            'subscriber',
            ['input' => ['key' => 'a', 'value' => 'b']],
        );

        self::assertSame(200, $greeting['status']);
        self::assertSame(['greeting' => 'Hello Ada'], $greeting['body']);
        self::assertGreaterThanOrEqual(400, $invalid['status']);
        self::assertSame(200, $saved['status']);
        self::assertSame(['saved' => true], $saved['body']);
        // The ability is not listed for a subscriber, so running it answers as an unknown one
        // does, exactly as the single-item endpoint does, and nothing ran.
        self::assertSame(404, $refused['status']);
        self::assertNotSame(['saved' => true], $refused['body']);
    }

    public function testRegisteringOutsideTheAbilitiesHookIsRefusedOnARealSite(): void
    {
        $result = Site::evaluate(<<<'PHP'
            use JOOservices\Core\Adapter\WordPress\Abilities\AbilityDefinition;
            use JOOservices\Core\Adapter\WordPress\Abilities\AbilityRegistrationException;
            use JOOservices\Core\Adapter\WordPress\Abilities\WordPressAbilities;
            use JOOservices\Core\Adapter\WordPress\Identity\WordPressPolicyAuthority;
            use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
            use JOOservices\Core\Capability\Schema\SchemaLoader;
            use JOOservices\Core\Kernel\Kernel;

            $container = Kernel::container();
            $adapter = new WordPressAbilities(
                static fn (): array => [],
                new AbilityDefinition($container->get(SchemaLoader::class)),
                new WordPressPolicyAuthority(),
                $container->get(CapabilityDispatcher::class),
            );
            $before = count(wp_get_abilities());
            $refusal = [];
            foreach (['registerAbilities', 'registerCategory'] as $method) {
                try {
                    $adapter->$method();
                    $refusal[$method] = 'not refused';
                } catch (AbilityRegistrationException $exception) {
                    $refusal[$method] = $exception->getMessage();
                }
            }
            joos_result(['refusal' => $refusal, 'before' => $before, 'after' => count(wp_get_abilities())]);
            PHP);

        self::assertStringContainsString('wp_abilities_api_init', self::text($result, 'refusal', 'registerAbilities'));
        self::assertStringContainsString(
            'wp_abilities_api_categories_init',
            self::text($result, 'refusal', 'registerCategory'),
        );
        self::assertSame($result['before'], $result['after']);
    }

    /**
     * @param array<mixed> $document
     */
    private static function at(array $document, string ...$path): mixed
    {
        $value = $document;

        foreach ($path as $step) {
            if (!is_array($value) || !array_key_exists($step, $value)) {
                return null;
            }

            $value = $value[$step];
        }

        return $value;
    }

    /**
     * @param array<mixed> $document
     */
    private static function text(array $document, string ...$path): string
    {
        $value = self::at($document, ...$path);

        return is_string($value) ? $value : '';
    }

    private static function port(): int
    {
        $fromEnvironment = getenv('WP_TEST_ENV_FILE');
        $file = is_string($fromEnvironment) && $fromEnvironment !== ''
            ? $fromEnvironment
            : dirname(__DIR__, 2) . '/.env.test';

        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (str_starts_with($line, 'WP_TEST_PORT=')) {
                return (int) trim(substr($line, strlen('WP_TEST_PORT=')), "\"'");
            }
        }

        throw new RuntimeException('WP_TEST_PORT is missing from the test environment file.');
    }

    private static function writeSchemas(): string
    {
        $schemas = [
            'input.json' => [
                'type' => 'object',
                'properties' => ['name' => ['type' => 'string']],
                'additionalProperties' => false,
            ],
            'output.json' => [
                'type' => 'object',
                'properties' => ['greeting' => ['type' => 'string']],
                'required' => ['greeting'],
                'additionalProperties' => false,
            ],
            'settings-input.json' => [
                'description' => 'Saves a site setting.',
                'type' => 'object',
                'properties' => ['key' => ['type' => 'string'], 'value' => ['type' => 'string']],
                'required' => ['key', 'value'],
                'additionalProperties' => false,
            ],
            'settings-output.json' => [
                'type' => 'object',
                'properties' => ['saved' => ['type' => 'boolean']],
                'required' => ['saved'],
                'additionalProperties' => false,
            ],
        ];
        $code = '$directory = ' . var_export(self::SCHEMA_DIR, true) . ";\n"
            . "if (!is_dir(\$directory) && !mkdir(\$directory, 0775, true) && !is_dir(\$directory)) {\n"
            . "    throw new RuntimeException('Could not create the schema directory.');\n}\n";

        foreach ($schemas as $file => $document) {
            $code .= 'file_put_contents($directory . ' . var_export('/' . $file, true) . ', '
                . var_export(json_encode($document, JSON_THROW_ON_ERROR), true) . ");\n";
        }

        return $code;
    }

    /**
     * The wiring the kernel will do: register the contracts, build the adapter, listen. It
     * is a must-use plugin so that it runs on every request the HTTP calls make.
     */
    private static function writeMuPlugin(): string
    {
        $plugin = <<<'PHP'
            <?php
            declare(strict_types=1);

            use JOOservices\Core\Adapter\WordPress\Abilities\AbilityDefinition;
            use JOOservices\Core\Adapter\WordPress\Abilities\WordPressAbilities;
            use JOOservices\Core\Adapter\WordPress\Identity\WordPressPolicyAuthority;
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
            use JOOservices\Core\Kernel\Kernel;
            use Psr\Container\ContainerInterface;

            // WordPress offers application passwords only over https or on a local site.
            add_filter('wp_is_application_passwords_available', '__return_true');

            add_action('plugins_loaded', static function (): void {
                if (!Kernel::booted()) {
                    return;
                }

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
                                if ($this->id === 'joos98.settings.handler') {
                                    return ['saved' => true];
                                }

                                $name = is_array($input) && is_string($input['name'] ?? null)
                                    ? $input['name']
                                    : 'world';

                                return ['greeting' => 'Hello ' . $name];
                            }
                        };
                    }

                    public function has(string $id): bool
                    {
                        return in_array($id, ['joos98.greeting.handler', 'joos98.settings.handler'], true);
                    }
                };
                $contract = static fn (
                    string $key,
                    string $handler,
                    string $input,
                    string $output,
                    string $policy,
                    SideEffectClass $effect,
                    bool $enabled,
                    bool $showInRest,
                ): CapabilityContract => new CapabilityContract(
                    CapabilityKey::fromString($key),
                    new CapabilityHandlerReference($handler),
                    new SchemaReference('schemas/joowp98/' . $input),
                    new SchemaReference('schemas/joowp98/' . $output),
                    new PolicyRequirement($policy),
                    $effect,
                    TransactionMode::NONE,
                    IdempotencyRule::IDEMPOTENT,
                    new ExposureFlags(false, new AbilityExposure($enabled, $showInRest), false),
                );
                $contracts = [
                    $contract(
                        'joos98.greeting@v1', 'joos98.greeting.handler', 'input.json', 'output.json',
                        'read', SideEffectClass::PURE, true, true,
                    ),
                    $contract(
                        'joos98.admin-settings@v1', 'joos98.settings.handler',
                        'settings-input.json', 'settings-output.json',
                        'manage_options', SideEffectClass::LOCAL_WRITE, true, true,
                    ),
                    $contract(
                        'joos98.internal@v1', 'joos98.greeting.handler', 'input.json', 'output.json',
                        'read', SideEffectClass::PURE, true, false,
                    ),
                    $contract(
                        'joos98.off@v1', 'joos98.greeting.handler', 'input.json', 'output.json',
                        'read', SideEffectClass::PURE, false, false,
                    ),
                ];
                $container = Kernel::container();
                $registry = $container->get(CapabilityRegistry::class);

                foreach ($contracts as $one) {
                    $registry->register($one, $handlers);
                }

                (new WordPressAbilities(
                    static fn (): array => $contracts,
                    new AbilityDefinition($container->get(SchemaLoader::class)),
                    new WordPressPolicyAuthority(),
                    $container->get(CapabilityDispatcher::class),
                ))->listen();
            }, 1);
            PHP;

        return 'file_put_contents(' . var_export(self::MU_PLUGIN, true) . ', '
            . var_export($plugin . "\n", true) . ");\n";
    }

    /**
     * @param array{status: int, headers: array<string, string>, body: array<mixed>} $response
     * @return list<string>
     */
    private function names(array $response): array
    {
        $names = [];

        foreach ($response['body'] as $ability) {
            if (is_array($ability) && is_string($ability['name'] ?? null)) {
                $names[] = $ability['name'];
            }
        }

        return $names;
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function get(string $path, ?string $role): array
    {
        return $this->send('GET', $path, $role, null);
    }

    /**
     * @param array<string, mixed>|null $json
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function send(string $method, string $path, ?string $role, ?array $json): array
    {
        $headers = ['Accept: application/json'];

        if ($role !== null) {
            $user = self::$users[$role];
            $headers[] = 'Authorization: Basic ' . base64_encode($user['login'] . ':' . $user['password']);
        }

        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
        ]]);
        // The stream's own metadata carries the response headers on every PHP version; the
        // $http_response_header variable is deprecated from 8.5 and its replacement is not in 8.3.
        $stream = @fopen(self::$baseUrl . $path, 'r', false, $context);

        if ($stream === false) {
            throw new RuntimeException('The disposable site did not answer ' . $method . ' ' . $path . '.');
        }

        $raw = stream_get_contents($stream);
        $wrapper = stream_get_meta_data($stream)['wrapper_data'] ?? [];
        fclose($stream);
        $responseHeaders = is_array($wrapper) ? array_filter($wrapper, is_string(...)) : [];

        $status = 0;
        $parsed = [];

        foreach ($responseHeaders as $line) {
            if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $matches) === 1) {
                $status = (int) $matches[1];
                continue;
            }

            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $parsed[strtolower(trim($name))] = trim($value);
            }
        }

        $body = json_decode(is_string($raw) ? $raw : '', true);

        return ['status' => $status, 'headers' => $parsed, 'body' => is_array($body) ? $body : []];
    }
}
