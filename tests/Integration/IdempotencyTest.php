<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-141 on a disposable WordPress: a retried write answered once.
 *
 * Every call below is its own HTTP request in its own PHP process, which is the only way
 * to prove what the table and the unique key behind it guarantee. role.create@v1 is the
 * write under test because its second execution is visible: a slug that is taken is
 * refused, so an answer that succeeds while the role exists is a replay and not the work
 * done twice.
 */
final class IdempotencyTest extends TestCase
{
    private const ROLE_CREATE = '/wp-json/joos/v1/capabilities/role/create/v1';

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
        $administrator = Site::evaluate('$run = ' . var_export($run, true) . ";\n" . <<<'PHP'
            add_filter('wp_is_application_passwords_available', '__return_true');
            $active = get_option('active_plugins');
            $active = is_array($active) ? $active : [];
            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            $login = 'joos141-admin-' . $run;
            $id = wp_insert_user([
                'user_login' => $login,
                'user_pass' => wp_generate_password(24),
                'user_email' => $login . '@example.test',
                'role' => 'administrator',
            ]);
            if (is_wp_error($id)) {
                throw new RuntimeException($id->get_error_message());
            }
            $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos141']);
            joos_result(['id' => $id, 'login' => $login, 'password' => $password[0]]);
            PHP);
        self::$administrator = $administrator;
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAC1ARepeatOfOneKeyAnswersTheFirstResultAndRunsTheEffectOnce(): void
    {
        $key = 'joos141-' . bin2hex(random_bytes(6));
        $slug = 'joos141_once_' . bin2hex(random_bytes(3));

        $first = $this->post(self::ROLE_CREATE, ['slug' => $slug, 'name' => 'Once'], [
            'Idempotency-Key: ' . $key,
        ]);
        $second = $this->post(self::ROLE_CREATE, ['slug' => $slug, 'name' => 'Once'], [
            'Idempotency-Key: ' . $key,
        ]);

        self::assertSame(200, $first['status'], (string) json_encode($first['body']));
        // A second execution would have found the slug taken and refused it, so an answer
        // equal to the first is the record and not the work done twice.
        self::assertSame(200, $second['status'], (string) json_encode($second['body']));
        // The data is the first attempt's answer. The request id is not: it identifies
        // the attempt being served now, and a replay may not claim the first one's.
        self::assertSame($first['body']['data'] ?? null, $second['body']['data'] ?? null);
        self::assertNotSame(self::requestId($first), self::requestId($second));
        self::assertSame(1, $this->records($key), 'One key is one record.');
        self::assertTrue($this->roleExists($slug));
    }

    public function testTheSameRequestWithoutAKeyRunsAgainAndIsRefusedBecauseItDid(): void
    {
        // The counter-proof of AC1: with no key the second attempt really executes, and
        // the taken slug refuses it. The key is what changes that, not the handler.
        $slug = 'joos141_twice_' . bin2hex(random_bytes(3));

        $first = $this->post(self::ROLE_CREATE, ['slug' => $slug, 'name' => 'Twice']);
        $second = $this->post(self::ROLE_CREATE, ['slug' => $slug, 'name' => 'Twice']);

        self::assertSame(200, $first['status'], (string) json_encode($first['body']));
        self::assertSame(409, $second['status']);
        self::assertSame('joos.conflict', $second['body']['code'] ?? null);
    }

    public function testAC2TheSameKeyWithAnotherRequestIsRefusedRatherThanAnswered(): void
    {
        $key = 'joos141-' . bin2hex(random_bytes(6));
        $first = 'joos141_body_a_' . bin2hex(random_bytes(3));
        $other = 'joos141_body_b_' . bin2hex(random_bytes(3));

        $this->post(self::ROLE_CREATE, ['slug' => $first, 'name' => 'Body A'], ['Idempotency-Key: ' . $key]);
        $changed = $this->post(self::ROLE_CREATE, ['slug' => $other, 'name' => 'Body B'], [
            'Idempotency-Key: ' . $key,
        ]);

        self::assertSame(409, $changed['status'], (string) json_encode($changed['body']));
        self::assertSame('joos.conflict', $changed['body']['code'] ?? null);
        self::assertFalse($this->roleExists($other), 'The refused attempt must not have created a role.');
    }

    public function testAC3TwoSimultaneousAttemptsOfOneKeyProduceExactlyOneEffect(): void
    {
        $key = 'joos141-' . bin2hex(random_bytes(6));
        $slug = 'joos141_race_' . bin2hex(random_bytes(3));

        $answers = $this->simultaneously(self::ROLE_CREATE, ['slug' => $slug, 'name' => 'Race'], $key);

        $statuses = array_map(static fn (array $answer): int => $answer['status'], $answers);

        // One attempt wins the key. The other either reads its record once it is there,
        // which is 200, or learns it is still in flight, which is 409 in progress. What it
        // never does is run the write: that would be the taken slug refusing it with
        // joos.conflict, and neither answer may be that.
        self::assertContains(200, $statuses, (string) json_encode($answers));

        foreach ($answers as $answer) {
            self::assertContains(
                $answer['status'],
                [200, 409],
                'Neither attempt may answer anything else: ' . (string) json_encode($answer['body']),
            );
            self::assertContains(
                $answer['body']['code'] ?? null,
                [null, 'joos.idempotency.in_progress'],
                'An attempt ran the effect a second time: ' . (string) json_encode($answer['body']),
            );
        }

        self::assertSame(1, $this->records($key));
        self::assertTrue($this->roleExists($slug));
    }

    public function testAC4AKeyWhoseRecordHasExpiredIsFreeAgain(): void
    {
        // The same pair of requests as AC2 with nothing changed but the window: before it
        // has passed the key is spent, after it has the key is one nobody has used.
        $key = 'joos141-' . bin2hex(random_bytes(6));
        $first = 'joos141_window_a_' . bin2hex(random_bytes(3));
        $other = 'joos141_window_b_' . bin2hex(random_bytes(3));

        $this->post(self::ROLE_CREATE, ['slug' => $first, 'name' => 'Window A'], ['Idempotency-Key: ' . $key]);
        $spent = $this->post(self::ROLE_CREATE, ['slug' => $other, 'name' => 'Window B'], [
            'Idempotency-Key: ' . $key,
        ]);

        self::assertSame(409, $spent['status'], (string) json_encode($spent['body']));

        $this->expire($key);

        $afterward = $this->post(self::ROLE_CREATE, ['slug' => $other, 'name' => 'Window B'], [
            'Idempotency-Key: ' . $key,
        ]);

        self::assertSame(200, $afterward['status'], (string) json_encode($afterward['body']));
        self::assertTrue($this->roleExists($other));
        self::assertSame(1, $this->records($key), 'The expired row is replaced, not kept beside the new one.');
    }

    public function testAKeyLongerThanTheColumnIsRefusedRatherThanTruncated(): void
    {
        $slug = 'joos141_long_' . bin2hex(random_bytes(3));

        $refused = $this->post(self::ROLE_CREATE, ['slug' => $slug, 'name' => 'Long'], [
            'Idempotency-Key: ' . str_repeat('k', 129),
        ]);

        self::assertSame(400, $refused['status'], (string) json_encode($refused['body']));
        self::assertSame('joos.idempotency.key_invalid', $refused['body']['code'] ?? null);
        self::assertFalse($this->roleExists($slug));
    }

    /**
     * The identifier of the attempt an answer came from.
     *
     * @param array{status: int, headers: array<string, string>, body: array<mixed>, raw: string} $answer
     */
    private static function requestId(array $answer): ?string
    {
        $meta = $answer['body']['meta'] ?? null;
        $requestId = is_array($meta) ? ($meta['request_id'] ?? null) : null;

        return is_string($requestId) ? $requestId : null;
    }

    /**
     * How many records the table holds for one key, counted in the site itself.
     */
    private function records(string $key): int
    {
        /** @var array{count?: int} $answer */
        $answer = Site::evaluate('$key = ' . var_export($key, true) . ";\n" . <<<'PHP'
            global $wpdb;
            $count = $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'joos_idempotency WHERE idempotency_key = %s',
                $key,
            ));
            joos_result(['count' => (int) $count]);
            PHP);

        return $answer['count'] ?? -1;
    }

    /**
     * Moves the record of one key out of its window, which is what time would do.
     */
    private function expire(string $key): void
    {
        /** @var array{moved?: int} $answer */
        $answer = Site::evaluate('$key = ' . var_export($key, true) . ";\n" . <<<'PHP'
            global $wpdb;
            $moved = $wpdb->query($wpdb->prepare(
                'UPDATE ' . $wpdb->prefix . 'joos_idempotency'
                . ' SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY) WHERE idempotency_key = %s',
                $key,
            ));
            wp_cache_flush();
            joos_result(['moved' => (int) $moved]);
            PHP);

        self::assertSame(1, $answer['moved'] ?? null, 'The record of that key was not there to expire.');
    }

    private function roleExists(string $slug): bool
    {
        /** @var array{exists?: bool} $answer */
        $answer = Site::evaluate('$slug = ' . var_export($slug, true) . ";\n" . <<<'PHP'
            joos_result(['exists' => get_role($slug) !== null]);
            PHP);

        return ($answer['exists'] ?? null) === true;
    }

    /**
     * Two requests on the wire at once, which is the only way to prove what the unique
     * key behind the claim guarantees.
     *
     * @param array<string, mixed> $body
     * @return list<array{status: int, headers: array<string, string>, body: array<mixed>, raw: string}>
     */
    private function simultaneously(string $path, array $body, string $key): array
    {
        $multi = curl_multi_init();
        $handles = [];

        for ($attempt = 0; $attempt < 2; ++$attempt) {
            $handle = curl_init(self::$baseUrl . $path);

            if ($handle === false) {
                throw new RuntimeException('Could not prepare a request.');
            }

            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => (string) json_encode($body, JSON_THROW_ON_ERROR),
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json, application/problem+json',
                    'Content-Type: application/json',
                    'Authorization: Basic ' . base64_encode(
                        self::$administrator['login'] . ':' . self::$administrator['password'],
                    ),
                    'Idempotency-Key: ' . $key,
                ],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
            ]);
            curl_multi_add_handle($multi, $handle);
            $handles[] = $handle;
        }

        $running = null;

        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 1.0);
        } while ($running > 0);

        $answers = [];

        foreach ($handles as $handle) {
            $raw = curl_multi_getcontent($handle);
            $decoded = json_decode(is_string($raw) ? $raw : '', true);
            $answers[] = [
                'status' => (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
                'headers' => [],
                'body' => is_array($decoded) ? $decoded : [],
                'raw' => is_string($raw) ? $raw : '',
            ];
            curl_multi_remove_handle($multi, $handle);
        }

        return $answers;
    }

    /**
     * One POST as the administrator.
     *
     * @param array<string, mixed> $body
     * @param list<string> $extraHeaders
     * @return array{status: int, headers: array<string, string>, body: array<mixed>, raw: string}
     */
    private function post(string $path, array $body, array $extraHeaders = []): array
    {
        $headers = array_merge([
            'Accept: application/json, application/problem+json',
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode(
                self::$administrator['login'] . ':' . self::$administrator['password'],
            ),
        ], $extraHeaders);
        $stream = fopen(self::$baseUrl . $path, 'r', false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers),
            'content' => (string) json_encode($body, JSON_THROW_ON_ERROR),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
        ]]));

        if ($stream === false) {
            throw new RuntimeException('The disposable site did not answer ' . $path . '.');
        }

        return self::answer($stream);
    }

    /**
     * The status, the headers and the body of one answer, with the raw body kept so a 304
     * can be shown to carry none.
     *
     * @param resource $stream
     * @return array{status: int, headers: array<string, string>, body: array<mixed>, raw: string}
     */
    private static function answer($stream): array
    {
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

        $body = json_decode(is_string($raw) ? $raw : '', true);

        return [
            'status' => $status,
            'headers' => $seen,
            'body' => is_array($body) ? $body : [],
            'raw' => is_string($raw) ? $raw : '',
        ];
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
