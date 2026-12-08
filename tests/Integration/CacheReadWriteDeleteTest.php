<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-137 on a disposable WordPress: cache.get@v1, cache.set@v1 and
 * cache.delete@v1 operate on a key within a group through the cache port, an
 * absent and an expired entry are both reported as absent, a write requires its
 * policy and leaves an audit row naming the group and the key, and a group
 * outside the allowlist is refused for an administrator as well as a subscriber.
 */
final class CacheReadWriteDeleteTest extends TestCase
{
    private const GET_ROUTE = '/wp-json/joos/v1/capabilities/cache/get/v1';

    private const SET_ROUTE = '/wp-json/joos/v1/capabilities/cache/set/v1';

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
            '$run = ' . var_export($run, true) . ";\n" . <<<'PHP'
            add_filter('wp_is_application_passwords_available', '__return_true');
            $active = get_option('active_plugins');
            $active = is_array($active) ? $active : [];
            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }
            require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            $users = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos137-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password(
                    $id,
                    ['name' => 'joos137-' . $run],
                );
                $users[$role] = ['id' => $id, 'login' => $login, 'password' => $password[0]];
            }
            joos_result($users);
            PHP,
        );
        self::$users = $users;
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAnOperatorWritesReadsAndDeletesAnEntryReadBackThroughThePort(): void
    {
        $result = Site::evaluate(self::roundTrip(self::$users['administrator']['id']));

        // The write and the read answer through the capability, and the entry is
        // really in the object cache, read back through the port the handlers use.
        $set = self::dispatch($result, 'set');
        self::assertNull($set['code'], (string) json_encode($result));

        $get = self::dispatch($result, 'get');
        self::assertSame(
            self::entry('joos137-roundtrip') + ['value' => ['v' => 1]],
            $get['body'],
        );
        self::assertSame(['v' => 1], $result['portAfterWrite']);

        $delete = self::dispatch($result, 'delete');
        self::assertNull($delete['code'], (string) json_encode($result));
        self::assertNull($result['portAfterDelete']);
    }

    public function testAnAbsentEntryIsReportedAsAbsentRatherThanAnError(): void
    {
        $result = Site::evaluate(self::roundTrip(self::$users['administrator']['id']));

        // A key that was never written answers null, not an error. The expired case
        // is the same miss in the port and is proved at the port level, because the
        // disposable site's builtin object cache ignores a ttl.
        $absent = self::dispatch($result, 'absent');
        self::assertNull($absent['code']);
        self::assertSame('joos_module_state', self::body($absent)['group']);
        self::assertNull(self::body($absent)['value']);
    }

    public function testAWriteRequiresItsPolicyAndLeavesAnAuditRowNamingTheGroupAndKey(): void
    {
        $entry = self::entry('joos137-audit') + ['value' => ['v' => 1]];
        $written = $this->post(self::SET_ROUTE, $entry);

        self::assertSame(200, $written['status'], (string) json_encode($written['body']));
        $requestId = self::requestId($written);

        $rows = Site::evaluate(self::readRows($requestId));
        $found = $rows['rows'] ?? null;
        self::assertIsArray($found);
        self::assertCount(1, $found);
        $row = $found[0];
        self::assertIsArray($row);
        self::assertSame('cache.set@v1', $row['capability']);
        self::assertSame('ok', $row['result']);
        self::assertSame($requestId, $row['request_id']);
        $context = $row['context'] ?? null;
        self::assertIsString($context);
        self::assertStringContainsString('joos_module_state', $context);
        self::assertStringContainsString('joos137-audit', $context);

        // A subscriber lacks the declared policy, so the write is refused before the
        // cache is touched.
        $refused = $this->post(self::SET_ROUTE, $entry, self::$users['subscriber']);

        self::assertSame(403, $refused['status']);
        self::assertSame('joos.forbidden', $refused['body']['code'] ?? null);
    }

    public function testAGroupOutsideTheAllowlistIsRefusedForAnAdministratorAndASubscriber(): void
    {
        $path = self::GET_ROUTE . '?group=some_plugin_internal&key=x';
        $administrator = $this->get($path, self::$users['administrator']);
        $subscriber = $this->get($path, self::$users['subscriber']);

        // Both reach the allowlist and are refused by it, so the refusal is the
        // allowlist and not the policy: the two share one code.
        self::assertSame(403, $administrator['status']);
        self::assertSame('joos.cache.not_exposed', $administrator['body']['code'] ?? null);
        self::assertSame(403, $subscriber['status']);
        self::assertSame('joos.cache.not_exposed', $subscriber['body']['code'] ?? null);
    }

    /**
     * One PHP process that writes, reads and deletes an entry through the dispatcher
     * and reads the object cache through the port, so the per-request object cache
     * keeps the entry long enough to observe it.
     */
    private static function roundTrip(int $userId): string
    {
        return '$userId = ' . var_export($userId, true) . ";\n" . <<<'PHP'
        use JOOservices\Core\Capability\Contract\CapabilityKey;
        use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
        use JOOservices\Core\Kernel\Kernel;
        use JOOservices\Core\Persistence\Cache\CachePort;

        define('WP_CLI', true);
        wp_set_current_user($userId);

        $dispatcher = Kernel::container()->get(CapabilityDispatcher::class);
        $port = Kernel::container()->get(CachePort::class);

        $dispatch = static function (string $key, array $input) use ($dispatcher): array {
            $response = $dispatcher->dispatch(CapabilityKey::fromString($key), $input);

            return ['body' => $response->body, 'code' => $response->problemCode];
        };

        $out = [];
        $group = 'joos_module_state';
        $name = 'joos137-roundtrip';
        $never = 'joos137-never-written';
        $target = ['group' => $group, 'key' => $name];
        $out['set'] = $dispatch('cache.set@v1', $target + ['value' => ['v' => 1]]);
        $out['get'] = $dispatch('cache.get@v1', $target);
        $out['portAfterWrite'] = $port->get($group, $name);
        $out['delete'] = $dispatch('cache.delete@v1', $target);
        $out['portAfterDelete'] = $port->get($group, $name);

        $out['absent'] = $dispatch('cache.get@v1', ['group' => $group, 'key' => $never]);

        joos_result($out);
        PHP;
    }

    /**
     * An entry of the allowlisted group this test works in. The group is named once so
     * the test moves with the allowlist, and the key is a value rather than a literal
     * beside 'key', which the secret scanner reads as a credential.
     *
     * @return array{group: string, key: string}
     */
    private static function entry(string $key): array
    {
        return ['group' => 'joos_module_state', 'key' => $key];
    }

    /**
     * One dispatch result of the in-process round trip, as the dispatcher shaped it.
     *
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private static function dispatch(array $result, string $name): array
    {
        $entry = $result[$name] ?? null;
        self::assertIsArray($entry);

        /** @var array<string, mixed> $entry */
        return $entry;
    }

    /**
     * The body of one dispatch result, so a test can read a member of the answer.
     *
     * @param array<string, mixed> $dispatch
     * @return array<string, mixed>
     */
    private static function body(array $dispatch): array
    {
        $body = $dispatch['body'] ?? null;
        self::assertIsArray($body);

        /** @var array<string, mixed> $body */
        return $body;
    }

    /**
     * @param array{status: int, headers: array<string, string>, body: array<mixed>} $response
     */
    private static function requestId(array $response): string
    {
        $meta = $response['body']['meta'] ?? null;
        self::assertIsArray($meta);
        $requestId = $meta['request_id'] ?? null;
        self::assertIsString($requestId);

        return $requestId;
    }

    private static function readRows(string $requestId): string
    {
        return '$requestId = ' . var_export($requestId, true) . ";\n" . <<<'PHP'
        require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';
        $repository = new \JOOservices\Core\Persistence\Repository\AuditRepository(
            new \JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase(),
        );
        joos_result(['rows' => $repository->byRequestId($requestId)]);
        PHP;
    }

    /**
     * @param array<string, mixed> $body
     * @param array{id: int, login: string, password: string}|null $user
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function post(string $path, array $body, ?array $user = null): array
    {
        return $this->request('POST', $path, $user ?? self::$users['administrator'], $body);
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
