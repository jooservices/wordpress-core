<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-138 on a disposable WordPress: cache.flush@v1 refuses while the deployment
 * switch is off, names that switch in the refusal, shows what it would flush without
 * flushing it, and flushes the one group it was asked about while another group's entry
 * survives.
 *
 * The switch is a value the container holds, and the shipped value is off, which is what
 * the REST half of this test proves. Everything that needs it on is dispatched inside the
 * site with an enabled guard, over the real cache port, because no transport can turn a
 * deployment switch on and the entries and the audit row afterwards are the evidence.
 */
final class CacheFlushTest extends TestCase
{
    private const FLUSH_ROUTE = '/wp-json/joos/v1/capabilities/cache/flush/v1';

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
                $login = 'joos138-' . $role . '-' . $run;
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
                    ['name' => 'joos138-' . $run],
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

    public function testAC1FlushingIsRefusedWhileTheSwitchIsOffAndTheRefusalNamesIt(): void
    {
        // The shipped container holds the switch off, so this is what a real caller gets.
        $refused = $this->post(self::FLUSH_ROUTE, ['group' => 'joos_module_state', 'dry_run' => false]);

        self::assertSame(403, $refused['status'], (string) json_encode($refused['body']));
        self::assertSame('joos.cache.flush_disabled', $refused['body']['code'] ?? null);
        $detail = $refused['body']['detail'] ?? null;
        self::assertIsString($detail);
        // The refusal names what an operator has to set, which is AC1's second half.
        self::assertStringContainsString('JOOS_CACHE_FLUSH', $detail);
    }

    public function testASubscriberIsRefusedByThePolicyBeforeTheSwitchIsEvenConsulted(): void
    {
        $refused = $this->post(
            self::FLUSH_ROUTE,
            ['group' => 'joos_module_state', 'dry_run' => true],
            self::$users['subscriber'],
        );

        self::assertSame(403, $refused['status']);
        self::assertSame('joos.forbidden', $refused['body']['code'] ?? null);
    }

    public function testAC2ADryRunChangesNothingAndTheEntryIsStillThereAfterwards(): void
    {
        $result = Site::evaluate(self::flushRun(self::$users['administrator']['id']));

        $dryRun = self::dispatch($result, 'dryRun');
        self::assertNull($dryRun['code'], (string) json_encode($result));
        self::assertTrue(self::body($dryRun)['dry_run'] ?? null);
        self::assertSame(
            [['group' => 'joos_module_state', 'count' => null]],
            self::body($dryRun)['groups'] ?? null,
        );
        // Read through the port after the dry run: the entry the caller asked about is
        // still there, which is the only proof that nothing was flushed.
        self::assertSame(['v' => 1], $result['afterDryRun'] ?? null);
    }

    public function testAC3AndAC4ARealFlushEmptiesOneGroupAndLeavesTheOtherIntact(): void
    {
        $result = Site::evaluate(self::flushRun(self::$users['administrator']['id']));

        $flushed = self::dispatch($result, 'flush');
        self::assertNull($flushed['code'], (string) json_encode($result));
        self::assertFalse(self::body($flushed)['dry_run'] ?? null);
        self::assertSame(
            [['group' => 'joos_module_state', 'count' => null]],
            self::body($flushed)['groups'] ?? null,
        );
        // AC3: the group it was asked about is empty afterwards.
        self::assertNull($result['afterFlush'] ?? null);
        // AC4: the other exposed group still holds its entry.
        self::assertSame(['v' => 2], $result['otherGroupAfterFlush'] ?? null);
    }

    public function testAC3TheRealFlushLeavesAnAuditRowNamingTheGroup(): void
    {
        $result = Site::evaluate(self::flushRun(self::$users['administrator']['id']));
        $requestId = self::dispatch($result, 'flush')['requestId'] ?? null;
        self::assertIsString($requestId);

        $rows = Site::evaluate(self::readRows($requestId));
        $found = $rows['rows'] ?? null;
        self::assertIsArray($found);
        self::assertCount(1, $found);
        $row = $found[0];
        self::assertIsArray($row);

        self::assertSame('cache.flush@v1', $row['capability']);
        self::assertSame('ok', $row['result']);
        // The in-site dispatch runs as WP-CLI, which is the mechanism the row records.
        self::assertSame('wp_cli:' . self::$users['administrator']['id'], $row['actor']);
        $context = $row['context'] ?? null;
        self::assertIsString($context);
        self::assertStringContainsString('joos_module_state', $context);
    }

    public function testAGroupOutsideTheAllowlistIsRefusedEvenWithTheSwitchOn(): void
    {
        $result = Site::evaluate(self::flushRun(self::$users['administrator']['id']));

        $refused = self::dispatch($result, 'notExposed');
        self::assertSame('joos.cache.not_exposed', $refused['code']);
    }

    /**
     * One PHP process in which the site has turned the switch on, dispatching through the
     * real pipeline so the audit row is the one a real request would leave. The constant
     * is defined here because that is how a deployment allows flushing, and the adapter
     * reads it when it is asked rather than when the container was built.
     */
    private static function flushRun(int $userId): string
    {
        return '$userId = ' . var_export($userId, true) . ";\n" . <<<'PHP'
        require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';

        use JOOservices\Core\Cache\CacheFlushGuard;
        use JOOservices\Core\Capability\Contract\CapabilityKey;
        use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
        use JOOservices\Core\Kernel\Kernel;
        use JOOservices\Core\Persistence\Cache\CachePort;

        define('WP_CLI', true);
        define(CacheFlushGuard::SWITCH, true);
        wp_set_current_user($userId);

        $dispatcher = Kernel::container()->get(CapabilityDispatcher::class);
        $port = Kernel::container()->get(CachePort::class);
        $run = static function (array $input) use ($dispatcher): array {
            $response = $dispatcher->dispatch(CapabilityKey::fromString('cache.flush@v1'), $input);

            return [
                'body' => $response->body,
                'code' => $response->problemCode,
                'requestId' => $response->requestId,
            ];
        };

        $out = [];
        $port->set('joos_module_state', 'joos138-entry', ['v' => 1], 0);
        $port->set('joos_idempotency', 'joos138-other', ['v' => 2], 0);

        $out['dryRun'] = $run(['group' => 'joos_module_state', 'dry_run' => true]);
        $out['afterDryRun'] = $port->get('joos_module_state', 'joos138-entry');

        $out['flush'] = $run(['group' => 'joos_module_state', 'dry_run' => false]);
        $out['afterFlush'] = $port->get('joos_module_state', 'joos138-entry');
        $out['otherGroupAfterFlush'] = $port->get('joos_idempotency', 'joos138-other');

        $out['notExposed'] = $run(['group' => 'some_plugin_internal', 'dry_run' => true]);

        joos_result($out);
        PHP;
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
