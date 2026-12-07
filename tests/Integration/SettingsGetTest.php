<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-106 on a disposable WordPress: the capability Core ships answers over REST, as a
 * WordPress ability and through WP-CLI, with no module installed and nothing registered
 * by the test. What each transport returns is compared with the others, because the
 * promise of one dispatcher behind three surfaces is only kept if the three agree.
 */
final class SettingsGetTest extends TestCase
{
    private const ROUTE = '/wp-json/joos/v1/capabilities/settings/get/v1';

    private const ABILITY = '/wp-json/wp-abilities/v1/abilities/joos/settings-get-v1/run';

    private const SITE_NAME = 'JOOWP-106 disposable site';

    /** @var array{id: int, login: string, password: string} */
    private static array $administrator;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$baseUrl = 'http://127.0.0.1:' . self::port();

        $run = bin2hex(random_bytes(4));
        /** @var array{id: int, login: string, password: string} $administrator */
        $administrator = Site::evaluate(
            '$run = ' . var_export($run, true) . ";\n"
            . '$siteName = ' . var_export(self::SITE_NAME, true) . ";\n" . <<<'PHP'
            add_filter('wp_is_application_passwords_available', '__return_true');
            $active = get_option('active_plugins');
            $active = is_array($active) ? $active : [];
            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }
            update_option('blogname', $siteName);
            update_option('joos106_secret', 'a-token-no-caller-may-read');
            $login = 'joos106-admin-' . $run;
            $id = wp_insert_user([
                'user_login' => $login,
                'user_pass' => wp_generate_password(24),
                'user_email' => $login . '@example.test',
                'role' => 'administrator',
            ]);
            if (is_wp_error($id)) {
                throw new RuntimeException($id->get_error_message());
            }
            $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos106-' . $run]);
            joos_result(['id' => $id, 'login' => $login, 'password' => $password[0]]);
            PHP,
        );
        self::$administrator = $administrator;
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testTheSameSettingComesBackOverRestAsAnAbilityAndThroughTheCli(): void
    {
        $expected = ['key' => 'blogname', 'value' => self::SITE_NAME];
        $rest = $this->get(self::ROUTE . '?key=blogname', self::$administrator);
        $ability = $this->get(self::ABILITY . '?input[key]=blogname', self::$administrator);
        $cli = Site::evaluate(self::runCli('blogname'));

        self::assertSame(200, $rest['status'], (string) json_encode($rest['body']));
        self::assertSame($expected, $rest['body']['data'] ?? null);
        self::assertSame(200, $ability['status'], (string) json_encode($ability['body']));
        self::assertSame($expected, $ability['body']);
        self::assertSame($expected, $cli['body'] ?? null);
        self::assertSame(0, $cli['exitCode'] ?? null);
    }

    public function testAKeyCoreDoesNotExposeIsRefusedWithTheSameCodeEverywhere(): void
    {
        $rest = $this->get(self::ROUTE . '?key=joos106_secret', self::$administrator);
        $ability = $this->get(self::ABILITY . '?input[key]=joos106_secret', self::$administrator);
        $cli = Site::evaluate(self::runCli('joos106_secret'));

        // The stored value must not reach the caller by any of the three ways in.
        self::assertSame(403, $rest['status']);
        self::assertSame('joos.setting.not_exposed', $rest['body']['code'] ?? null);
        self::assertStringNotContainsString('a-token-no-caller-may-read', (string) json_encode($rest['body']));
        self::assertGreaterThanOrEqual(400, $ability['status']);
        self::assertStringNotContainsString('a-token-no-caller-may-read', (string) json_encode($ability['body']));
        self::assertSame('joos.setting.not_exposed', $cli['problemCode'] ?? null);
        self::assertSame(403, $cli['exitCode'] ?? null);
        $output = $cli['output'] ?? null;
        self::assertIsString($output);
        self::assertStringNotContainsString('a-token-no-caller-may-read', $output);
    }

    public function testTheRestAnswerCarriesTheRequestIdOfItsOwnDispatch(): void
    {
        $first = $this->get(self::ROUTE . '?key=blogname', self::$administrator);
        $second = $this->get(self::ROUTE . '?key=blogname', self::$administrator);

        $id = self::requestId($first);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $id);
        self::assertSame($id, $first['headers']['x-request-id'] ?? null);
        self::assertNotSame($id, self::requestId($second));
    }

    public function testAnAnonymousCallerIsRefusedBeforeAnythingIsRead(): void
    {
        $response = $this->get(self::ROUTE . '?key=blogname', null);

        self::assertSame(401, $response['status']);
        self::assertSame('joos.unauthenticated', $response['body']['code'] ?? null);
    }

    /**
     * The identifier the answer reports for its own dispatch.
     *
     * @param array{status: int, headers: array<string, string>, body: array<mixed>} $response
     */
    private static function requestId(array $response): string
    {
        $meta = $response['body']['meta'] ?? null;
        self::assertIsArray($meta);
        $id = $meta['request_id'] ?? null;
        self::assertIsString($id);

        return $id;
    }

    /**
     * Runs the generated WP-CLI command of the capability inside the site. WP-CLI is not
     * loaded in a web request, so the class is defined here and the registrar is asked
     * for the commands of the contracts the kernel registered at boot: the command under
     * test is Core's own, not one the test declared.
     */
    private static function runCli(string $key): string
    {
        return '$key = ' . var_export($key, true) . ";\n" . <<<'PHP'
        use JOOservices\Core\Adapter\WordPress\Cli\Capability\CapabilityCliRegistrar;
        use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
        use JOOservices\Core\Capability\Registry\CapabilityRegistry;
        use JOOservices\Core\Capability\Schema\SchemaLoader;
        use JOOservices\Core\Kernel\Kernel;

        $administrators = get_users(['role' => 'administrator', 'number' => 1]);
        wp_set_current_user($administrators[0]->ID);

        // WP-CLI defines both the constant and the class before WordPress loads. Core
        // reads the constant to know it is not serving an HTTP request.
        define('WP_CLI', true);

        eval(<<<'CLASS'
        class WP_CLI
        {
            /** @var list<array{name: string, command: callable}> */
            public static array $commands = [];

            /** @var list<string> */
            public static array $lines = [];

            /** @var list<int> */
            public static array $halts = [];

            /** @param array<mixed> $args */
            public static function add_command(string $name, callable $callable, array $args = []): void
            {
                self::$commands[] = ['name' => $name, 'command' => $callable];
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

        $container = Kernel::container();
        $registry = $container->get(CapabilityRegistry::class);
        CapabilityCliRegistrar::register(
            $registry->contracts(),
            $container->get(SchemaLoader::class),
            $container->get(CapabilityDispatcher::class),
        );

        $command = null;
        $names = [];
        foreach (WP_CLI::$commands as $registered) {
            $names[] = $registered['name'];
            if ($registered['name'] === 'joos core settings.get@v1') {
                $command = $registered['command'];
            }
        }
        if (!is_callable($command)) {
            throw new RuntimeException('Core registered no CLI command for settings.get@v1: ' . implode(', ', $names));
        }

        $result = $command([], ['key' => $key, 'format' => 'json']);

        joos_result([
            'commands' => $names,
            'body' => $result->body,
            'problemCode' => $result->problemCode,
            'exitCode' => $result->exitCode,
            'output' => $result->output,
        ]);
        PHP;
    }

    /**
     * @param array{id: int, login: string, password: string}|null $user
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function get(string $path, ?array $user): array
    {
        $headers = ['Accept: application/json, application/problem+json'];

        if ($user !== null) {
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
