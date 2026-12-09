<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use JOOservices\Core\Cache\CacheCapabilities;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-142 on a disposable WordPress: the limit cache.flush@v1 declares, enforced.
 *
 * Every call below is its own HTTP request in its own PHP process, so a counter that did
 * not outlive the process would let every one of them through: the refusal that arrives
 * on the call after the limit is the proof that the count is shared. The users are this
 * test's own, because the limit is per caller and a budget spent here must not refuse
 * another test's administrator. Each test that needs an exhausted budget spends its own
 * caller's, so no test here depends on another having run first.
 */
final class RateLimitTest extends TestCase
{
    private const FLUSH_ROUTE = '/wp-json/joos/v1/capabilities/cache/flush/v1';

    /**
     * A dry run goes through the whole pipeline and changes nothing, so the limit is
     * counted without a deployment switch and without emptying a cache thirty times.
     */
    private const DRY_FLUSH = ['group' => 'joos_module_state', 'dry_run' => true];

    /** @var array{id: int, login: string, password: string} */
    private static array $administrator;

    /** @var array{id: int, login: string, password: string} */
    private static array $otherAdministrator;

    /** @var array{id: int, login: string, password: string} */
    private static array $spender;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$baseUrl = 'http://127.0.0.1:' . self::port();

        $run = bin2hex(random_bytes(4));
        /** @var array<string, array{id: int, login: string, password: string}> $users */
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
            $roles = [
                'first' => 'administrator',
                'second' => 'administrator',
                'third' => 'administrator',
            ];
            foreach ($roles as $name => $role) {
                $login = 'joos142-' . $name . '-' . $run;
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
                    ['name' => 'joos142-' . $run],
                );
                $users[$name] = ['id' => $id, 'login' => $login, 'password' => $password[0]];
            }
            joos_result($users);
            PHP,
        );
        self::$administrator = $users['first'];
        self::$otherAdministrator = $users['second'];
        self::$spender = $users['third'];
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAC1AndAC4TheCallAfterTheLimitNeverReachesTheOperation(): void
    {
        // The shipped site holds the flush switch off, so a call that reaches the handler
        // is refused with joos.cache.flush_disabled. That is what makes this proof sharp:
        // every call within the limit reaches the handler and is refused by it, and the
        // call after the limit is refused by the limit instead and never gets there. The
        // calls are separate HTTP requests in separate processes, so a counter that did
        // not outlive the process would let every one of them through.
        for ($call = 1; $call <= CacheCapabilities::FLUSHES_A_WINDOW; ++$call) {
            $answer = $this->flush();

            self::assertSame(403, $answer['status'], 'Call ' . $call . ': ' . (string) json_encode($answer['body']));
            self::assertSame(
                'joos.cache.flush_disabled',
                self::code($answer),
                'Call ' . $call . ' did not reach the operation.',
            );
        }

        $refused = $this->flush();

        self::assertSame(429, $refused['status'], (string) json_encode($refused['body']));
        self::assertSame('joos.rate_limited', self::code($refused));
    }

    public function testAC2TheRefusalSaysWhenToRetryAndCarriesNoResult(): void
    {
        // This caller spends its own budget here, so the refusal is this test's own: it
        // holds whether the whole class runs or only this method does.
        for ($call = 1; $call <= CacheCapabilities::FLUSHES_A_WINDOW; ++$call) {
            $answer = $this->post(self::FLUSH_ROUTE, self::DRY_FLUSH, self::$spender);

            self::assertSame(403, $answer['status'], 'Call ' . $call . ': ' . (string) json_encode($answer['body']));
        }

        $refused = $this->post(self::FLUSH_ROUTE, self::DRY_FLUSH, self::$spender);

        self::assertSame(429, $refused['status'], (string) json_encode($refused['body']));

        $retryAfter = $refused['body']['retry_after'] ?? null;

        self::assertIsInt($retryAfter);
        self::assertGreaterThan(0, $retryAfter);
        self::assertLessThanOrEqual(CacheCapabilities::FLUSH_WINDOW_SECONDS, $retryAfter);
        // Nothing of the operation is reported: no result and no claim that anything was
        // flushed, which is what the refused call never reached.
        self::assertArrayNotHasKey('data', $refused['body']);
        self::assertArrayNotHasKey('groups', $refused['body']);
    }

    public function testAC3AnotherCallerKeepsItsOwnBudget(): void
    {
        // A caller of its own, with the same policy and the same capability: it reaches
        // the operation whatever another caller has spent, which is what per-caller
        // counting means.
        $answer = $this->post(self::FLUSH_ROUTE, self::DRY_FLUSH, self::$otherAdministrator);

        self::assertSame(403, $answer['status'], (string) json_encode($answer['body']));
        self::assertSame('joos.cache.flush_disabled', self::code($answer));
    }

    public function testACapabilityThatDeclaresNoLimitIsNotLimited(): void
    {
        // The reads beside the flush declare no limit, so the same caller that is over
        // the flush limit keeps reading.
        for ($call = 1; $call <= CacheCapabilities::FLUSHES_A_WINDOW + 1; ++$call) {
            $answer = $this->request(
                'GET',
                '/wp-json/joos/v1/capabilities/cache/get/v1?group=joos_module_state&key=joos142',
                self::$administrator,
                null,
            );

            self::assertSame(200, $answer['status'], 'Call ' . $call . ': ' . (string) json_encode($answer['body']));
        }
    }

    /**
     * The joos.* code of an answer, or null when it carries none.
     *
     * @param array{status: int, headers: array<string, string>, body: array<mixed>} $answer
     */
    private static function code(array $answer): ?string
    {
        $code = $answer['body']['code'] ?? null;

        return is_string($code) ? $code : null;
    }

    /**
     * One flush as the administrator of this test.
     *
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function flush(): array
    {
        return $this->post(self::FLUSH_ROUTE, self::DRY_FLUSH, self::$administrator);
    }

    /**
     * One POST as a given caller, or as this test's first administrator.
     *
     * @param array<string, mixed> $body
     * @param array{id: int, login: string, password: string}|null $user
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function post(string $path, array $body, ?array $user = null): array
    {
        return $this->request('POST', $path, $user ?? self::$administrator, $body);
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
