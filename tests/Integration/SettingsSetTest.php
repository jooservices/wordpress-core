<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-124 on a disposable WordPress: settings.set@v1 writes an allowlisted option and
 * settings.get@v1 reads back what it wrote, over REST and through WP-CLI, as an
 * administrator, as a subscriber and anonymously. A key outside the allowlist is refused
 * for both, and a credential written into an allowlisted option never comes back out.
 */
final class SettingsSetTest extends TestCase
{
    private const GET_ROUTE = '/wp-json/joos/v1/capabilities/settings/get/v1';

    private const SET_ROUTE = '/wp-json/joos/v1/capabilities/settings/set/v1';

    /** @var array{id: int, login: string, password: string} */
    private static array $administrator;

    /** @var array{id: int, login: string, password: string} */
    private static array $subscriber;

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
            '$run = ' . var_export($run, true) . ";\n"
            . <<<'PHP'
            add_filter('wp_is_application_passwords_available', '__return_true');
            $active = get_option('active_plugins');
            $active = is_array($active) ? $active : [];
            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }
            $users = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos124-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos124']);
                $users[$role] = ['id' => $id, 'login' => $login, 'password' => $password[0]];
            }
            joos_result($users);
            PHP,
        );
        self::$administrator = $users['administrator'];
        self::$subscriber = $users['subscriber'];
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAnAdministratorWritesAnAllowlistedSettingAndReadsBackWhatItWrote(): void
    {
        $written = $this->post(self::SET_ROUTE, ['key' => 'blogdescription', 'value' => 'Set by JOOWP-124']);

        self::assertSame(200, $written['status'], (string) json_encode($written['body']));
        self::assertSame(
            ['key' => 'blogdescription', 'value' => 'Set by JOOWP-124', 'changed' => true],
            $written['body']['data'] ?? null,
        );

        $read = $this->get(self::GET_ROUTE . '?key=blogdescription', self::$administrator);

        self::assertSame(
            ['key' => 'blogdescription', 'value' => 'Set by JOOWP-124'],
            $read['body']['data'] ?? null,
        );

        // Writing the same value again changes nothing, which is not a failure.
        $again = $this->post(self::SET_ROUTE, ['key' => 'blogdescription', 'value' => 'Set by JOOWP-124']);

        self::assertSame(200, $again['status']);
        $second = $again['body']['data'] ?? null;
        self::assertIsArray($second);
        self::assertFalse($second['changed']);
    }

    public function testTheCliWritesTheSameWayTheRestRouteDoes(): void
    {
        $result = Site::evaluate(
            self::runCli('settings.set@v1', ['key' => 'blogname', 'value' => 'Written by WP-CLI']),
        );

        $output = $result['output'] ?? '';
        self::assertSame(0, $result['exitCode'] ?? null, is_string($output) ? $output : '');
        self::assertSame(
            ['key' => 'blogname', 'value' => 'Written by WP-CLI', 'changed' => true],
            $result['body'] ?? null,
        );

        $read = $this->get(self::GET_ROUTE . '?key=blogname', self::$administrator);

        self::assertSame(['key' => 'blogname', 'value' => 'Written by WP-CLI'], $read['body']['data'] ?? null);
    }

    public function testAKeyOutsideTheAllowlistIsRefusedForBothOperations(): void
    {
        $read = $this->get(self::GET_ROUTE . '?key=admin_email', self::$administrator);
        $written = $this->post(self::SET_ROUTE, ['key' => 'admin_email', 'value' => 'nobody@example.test']);

        self::assertSame(403, $read['status']);
        self::assertSame('joos.setting.not_exposed', $read['body']['code'] ?? null);
        self::assertSame(403, $written['status']);
        self::assertSame('joos.setting.not_exposed', $written['body']['code'] ?? null);

        // The refused write really did not happen.
        $stored = Site::evaluate("joos_result(['value' => get_option('admin_email')]);");
        self::assertNotSame('nobody@example.test', $stored['value'] ?? null);
    }

    public function testACredentialWrittenIntoAnExposedSettingNeverComesBackOut(): void
    {
        $secret = 'Bearer joowp124.secret.value';
        $written = $this->post(self::SET_ROUTE, ['key' => 'blogdescription', 'value' => $secret]);
        $read = $this->get(self::GET_ROUTE . '?key=blogdescription', self::$administrator);
        $audited = Site::evaluate(self::auditContexts());

        self::assertSame(200, $written['status']);
        self::assertStringNotContainsString($secret, (string) json_encode($written['body']));
        self::assertStringNotContainsString($secret, (string) json_encode($read['body']));
        self::assertStringNotContainsString($secret, (string) json_encode($audited['contexts'] ?? []));
        // The site really stored it: redaction is for what is read back, not for the option.
        $stored = Site::evaluate("joos_result(['value' => get_option('blogdescription')]);");
        self::assertSame($secret, $stored['value'] ?? null);
    }

    public function testASubscriberAndAnAnonymousCallerAreBothRefused(): void
    {
        $subscriber = $this->get(self::GET_ROUTE . '?key=blogname', self::$subscriber);
        $anonymous = $this->get(self::GET_ROUTE . '?key=blogname', null);

        self::assertSame(403, $subscriber['status']);
        self::assertSame('joos.forbidden', $subscriber['body']['code'] ?? null);
        self::assertSame(401, $anonymous['status']);
        self::assertSame('joos.unauthenticated', $anonymous['body']['code'] ?? null);
    }

    /**
     * Runs a generated WP-CLI command inside the site as the administrator. WP-CLI is not
     * loaded in a web request, so the class is defined here and the registrar is asked for
     * the commands of the contracts the kernel registered at boot.
     *
     * @param array<string, string> $flags
     */
    private static function runCli(string $capability, array $flags): string
    {
        return '$capability = ' . var_export($capability, true) . ";\n"
            . '$flags = ' . var_export($flags, true) . ";\n" . <<<'PHP'
        use JOOservices\Core\Adapter\WordPress\Cli\Capability\CapabilityCliRegistrar;
        use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
        use JOOservices\Core\Capability\Registry\CapabilityRegistry;
        use JOOservices\Core\Capability\Schema\SchemaLoader;
        use JOOservices\Core\Kernel\Kernel;

        $administrators = get_users(['role' => 'administrator', 'number' => 1]);
        wp_set_current_user($administrators[0]->ID);

        define('WP_CLI', true);

        eval(<<<'CLASS'
        class WP_CLI
        {
            /** @var list<array{name: string, command: callable}> */
            public static array $commands = [];

            /** @param array<mixed> $args */
            public static function add_command(string $name, callable $callable, array $args = []): void
            {
                self::$commands[] = ['name' => $name, 'command' => $callable];
            }

            public static function line(string $message): void
            {
            }

            public static function halt(int $code): void
            {
            }
        }
        CLASS);

        $container = Kernel::container();
        CapabilityCliRegistrar::register(
            $container->get(CapabilityRegistry::class)->contracts(),
            $container->get(SchemaLoader::class),
            $container->get(CapabilityDispatcher::class),
        );

        $command = null;
        foreach (WP_CLI::$commands as $registered) {
            if ($registered['name'] === 'joos core ' . $capability) {
                $command = $registered['command'];
            }
        }
        if (!is_callable($command)) {
            throw new RuntimeException('Core registered no CLI command for ' . $capability . '.');
        }

        $result = $command([], $flags + ['format' => 'json']);

        joos_result([
            'body' => $result->body,
            'problemCode' => $result->problemCode,
            'exitCode' => $result->exitCode,
            'output' => $result->output,
        ]);
        PHP;
    }

    /**
     * The audit contexts of this run, so a test can say a credential reached no row.
     */
    private static function auditContexts(): string
    {
        return <<<'PHP'
        require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';
        $repository = new \JOOservices\Core\Persistence\Repository\AuditRepository(
            new \JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase()
        );
        $contexts = [];
        foreach (['settings.get@v1', 'settings.set@v1'] as $capability) {
            foreach ($repository->recentByCapability($capability, 20) as $row) {
                $contexts[] = $row['context'];
            }
        }
        joos_result(['contexts' => $contexts]);
        PHP;
    }

    /**
     * @param array<string, mixed> $body
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function post(string $path, array $body): array
    {
        return $this->request('POST', $path, self::$administrator, $body);
    }

    /**
     * @param array{id: int, login: string, password: string}|null $user
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function get(string $path, ?array $user): array
    {
        return $this->request('GET', $path, $user, null);
    }

    /**
     * One HTTP call to the disposable site, with the caller's application password when
     * there is a caller.
     *
     * @param array{id: int, login: string, password: string}|null $user
     * @param array<string, mixed>|null $body
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function request(string $method, string $path, ?array $user, ?array $body): array
    {
        $headers = ['Accept: application/json, application/problem+json'];

        if ($user !== null) {
            $headers[] = 'Authorization: Basic ' . base64_encode($user['login'] . ':' . $user['password']);
        }

        $options = [
            'method' => $method,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
        ];

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $options['content'] = (string) json_encode($body, JSON_THROW_ON_ERROR);
        }

        $options['header'] = implode("\r\n", $headers);
        $stream = fopen(self::$baseUrl . $path, 'r', false, stream_context_create(['http' => $options]));

        if ($stream === false) {
            throw new RuntimeException('The disposable site did not answer ' . $method . ' ' . $path . '.');
        }

        $raw = stream_get_contents($stream);
        $wrapper = stream_get_meta_data($stream)['wrapper_data'] ?? [];
        fclose($stream);
        $status = 0;
        $seen = [];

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
                $seen[strtolower(trim($name))] = trim($value);
            }
        }

        $decoded = json_decode(is_string($raw) ? $raw : '', true);

        return ['status' => $status, 'headers' => $seen, 'body' => is_array($decoded) ? $decoded : []];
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
