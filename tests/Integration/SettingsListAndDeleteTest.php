<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use JOOservices\Core\Audit\Redactor;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-125 on a disposable WordPress: settings.list@v1 returns the allowlisted
 * settings one page at a time, and settings.delete@v1 removes an allowlisted option,
 * refuses a key outside the allowlist, and reports one the site does not store.
 */
final class SettingsListAndDeleteTest extends TestCase
{
    private const LIST_ROUTE = '/wp-json/joos/v1/capabilities/settings/list/v1';

    private const DELETE_ROUTE = '/wp-json/joos/v1/capabilities/settings/delete/v1';

    private const GET_ROUTE = '/wp-json/joos/v1/capabilities/settings/get/v1';

    /** @var list<string> */
    private const EXPOSED = [
        'blogdescription',
        'blogname',
        'date_format',
        'start_of_week',
        'time_format',
        'timezone_string',
    ];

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
                $login = 'joos125-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos125']);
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

    public function testAnAdministratorIsShownTheAllowlistedSettingsAndNothingElse(): void
    {
        Site::evaluate(<<<'PHP'
        update_option('blogdescription', 'Listed by JOOWP-125');
        update_option('joos125_secret', 'a-token-no-caller-may-list');
        joos_result([]);
        PHP);
        $response = $this->get(self::LIST_ROUTE, self::$administrator);

        self::assertSame(200, $response['status'], (string) json_encode($response['body']));
        $data = $response['body']['data'] ?? null;
        self::assertIsArray($data);
        self::assertNull($data['next'] ?? null);
        $items = $data['items'] ?? null;
        self::assertIsArray($items);
        self::assertSame(self::EXPOSED, array_column($items, 'key'));
        $byKey = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            $key = $item['key'] ?? null;
            self::assertIsString($key);
            $byKey[$key] = $item['value'] ?? null;
        }

        self::assertSame('Listed by JOOWP-125', $byKey['blogdescription'] ?? null);
        self::assertStringNotContainsString('a-token-no-caller-may-list', (string) json_encode($response['body']));
    }

    public function testACredentialIsRedactedTheSameWayASingleReadWould(): void
    {
        $secret = 'Bearer joowp125.secret.value';
        Site::evaluate(
            'update_option(\'blogdescription\', ' . var_export($secret, true) . ");\njoos_result([]);\n",
        );
        $listed = $this->get(self::LIST_ROUTE, self::$administrator);
        $read = $this->get(self::GET_ROUTE . '?key=blogdescription', self::$administrator);

        self::assertSame(200, $listed['status'], (string) json_encode($listed['body']));
        self::assertSame(200, $read['status'], (string) json_encode($read['body']));
        $listedData = $listed['body']['data'] ?? null;
        self::assertIsArray($listedData);
        $items = $listedData['items'] ?? null;
        self::assertIsArray($items);
        $description = null;

        foreach ($items as $item) {
            if (is_array($item) && ($item['key'] ?? null) === 'blogdescription') {
                $description = $item['value'] ?? null;
            }
        }

        $readData = $read['body']['data'] ?? null;
        self::assertIsArray($readData);
        self::assertSame(Redactor::PLACEHOLDER, $description);
        self::assertSame(Redactor::PLACEHOLDER, $readData['value'] ?? null);
        self::assertStringNotContainsString($secret, (string) json_encode($listed['body']));
        self::assertStringNotContainsString($secret, (string) json_encode($read['body']));
    }

    public function testItWalksEveryPageOfAResultLargerThanOnePage(): void
    {
        $seen = [];
        $cursor = null;
        $pages = 0;

        do {
            $query = 'pageSize=2';

            if (is_string($cursor)) {
                $query .= '&cursor=' . rawurlencode($cursor);
            }

            $response = $this->get(self::LIST_ROUTE . '?' . $query, self::$administrator);
            self::assertSame(200, $response['status'], (string) json_encode($response['body']));
            $data = $response['body']['data'] ?? null;
            self::assertIsArray($data);
            $items = $data['items'] ?? null;
            self::assertIsArray($items);
            self::assertNotSame([], $items);
            self::assertLessThanOrEqual(2, count($items));

            foreach ($items as $item) {
                self::assertIsArray($item);
                $seen[] = $item['key'] ?? null;
                $next = $data['next'] ?? null;

                if (is_string($next)) {
                    self::assertNotSame($item['key'] ?? null, $next);
                }
            }

            $cursor = $data['next'] ?? null;
            self::assertTrue($cursor === null || is_string($cursor));
            ++$pages;
        } while (is_string($cursor) && $pages < 10);

        // The page count is the whole allowlist: the loop stops early only when next
        // is null, so a cursor that never ended would be counted as the safety cap.
        self::assertSame((int) ceil(count(self::EXPOSED) / 2), $pages);
        self::assertSame(self::EXPOSED, $seen);
    }

    public function testAnAllowlistedSettingIsRemovedAndAMissingOneIsNotASuccess(): void
    {
        Site::evaluate(<<<'PHP'
        update_option('blogdescription', 'Remove me');
        joos_result([]);
        PHP);
        $removed = $this->post(self::DELETE_ROUTE, ['key' => 'blogdescription']);

        self::assertSame(200, $removed['status'], (string) json_encode($removed['body']));
        self::assertSame(['key' => 'blogdescription'], $removed['body']['data'] ?? null);
        $stored = Site::evaluate("joos_result(['value' => get_option('blogdescription', null)]);");
        self::assertNull($stored['value'] ?? null);

        $again = $this->post(self::DELETE_ROUTE, ['key' => 'blogdescription']);

        self::assertSame(404, $again['status'], (string) json_encode($again['body']));
        self::assertSame('joos.not_found', $again['body']['code'] ?? null);
    }

    public function testAKeyOutsideTheAllowlistIsRefusedWithTheSameCodeAWriteUses(): void
    {
        $before = Site::evaluate("joos_result(['value' => get_option('admin_email')]);");
        $response = $this->post(self::DELETE_ROUTE, ['key' => 'admin_email']);
        $after = Site::evaluate("joos_result(['value' => get_option('admin_email')]);");

        self::assertSame(403, $response['status'], (string) json_encode($response['body']));
        self::assertSame('joos.setting.not_exposed', $response['body']['code'] ?? null);
        self::assertSame($before['value'] ?? null, $after['value'] ?? null);
    }

    public function testASubscriberAndAnAnonymousCallerAreRefused(): void
    {
        $subscriberList = $this->get(self::LIST_ROUTE, self::$subscriber);
        $anonymousList = $this->get(self::LIST_ROUTE, null);
        $subscriberDelete = $this->postAs(self::DELETE_ROUTE, ['key' => 'blogdescription'], self::$subscriber);
        $anonymousDelete = $this->postAs(self::DELETE_ROUTE, ['key' => 'blogdescription'], null);

        self::assertSame(403, $subscriberList['status']);
        self::assertSame('joos.forbidden', $subscriberList['body']['code'] ?? null);
        self::assertSame(401, $anonymousList['status']);
        self::assertSame('joos.unauthenticated', $anonymousList['body']['code'] ?? null);
        self::assertSame(403, $subscriberDelete['status']);
        self::assertSame('joos.forbidden', $subscriberDelete['body']['code'] ?? null);
        self::assertSame(401, $anonymousDelete['status']);
        self::assertSame('joos.unauthenticated', $anonymousDelete['body']['code'] ?? null);
    }

    public function testTheCliListsOnePageAndDeletesTheSameWay(): void
    {
        Site::evaluate(<<<'PHP'
        update_option('timezone_string', 'UTC');
        joos_result([]);
        PHP);
        $listed = Site::evaluate(self::runCli('settings.list@v1', ['pageSize' => '2']));
        $removed = Site::evaluate(self::runCli('settings.delete@v1', ['key' => 'timezone_string']));

        self::assertSame(0, $listed['exitCode'] ?? null, (string) json_encode($listed));
        $body = $listed['body'] ?? null;
        self::assertIsArray($body);
        $items = $body['items'] ?? null;
        self::assertIsArray($items);
        self::assertCount(2, $items);
        self::assertIsString($body['next'] ?? null);
        self::assertSame(0, $removed['exitCode'] ?? null, (string) json_encode($removed));
        self::assertSame(['key' => 'timezone_string'], $removed['body'] ?? null);
        $stored = Site::evaluate("joos_result(['value' => get_option('timezone_string', null)]);");
        self::assertNull($stored['value'] ?? null);
    }

    /**
     * Runs a generated WP-CLI command inside the site as the administrator.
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
     * @param array<string, mixed> $body
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function post(string $path, array $body): array
    {
        return $this->postAs($path, $body, self::$administrator);
    }

    /**
     * Sends the call as the given user. A null user carries no credentials, so the
     * answer is about who is calling and not about the option.
     *
     * @param array<string, mixed> $body
     * @param array{id: int, login: string, password: string}|null $user
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function postAs(string $path, array $body, ?array $user): array
    {
        return $this->request('POST', $path, $user, $body);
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
