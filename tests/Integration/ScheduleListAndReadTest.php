<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-133 on a disposable WordPress: the scheduled events WordPress really holds come
 * back from the read, and the delay of an overdue one is measured. The list is not driven
 * over REST here: see the report, an empty or paged request is refused by validation.
 */
final class ScheduleListAndReadTest extends TestCase
{
    private const GET = '/wp-json/joos/v1/capabilities/schedule/get/v1';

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
            '$run = ' . var_export($run, true) . ";\n" . <<<'PHP'
            add_filter('wp_is_application_passwords_available', '__return_true');
            $active = get_option('active_plugins');
            $active = is_array($active) ? $active : [];
            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }
            $future = time() + 86400;
            wp_schedule_single_event($future, 'joos133_a', ['one']);
            wp_schedule_single_event($future, 'joos133_a', ['two']);
            wp_schedule_single_event($future + 1, 'joos133_b', []);
            wp_schedule_single_event(time() - 3600, 'joos133_late', []);
            wp_schedule_event($future + 2, 'hourly', 'joos133_repeat', ['x']);
            $login = 'joos133-admin-' . $run;
            $id = wp_insert_user([
                'user_login' => $login,
                'user_pass' => wp_generate_password(24),
                'user_email' => $login . '@example.test',
                'role' => 'administrator',
            ]);
            if (is_wp_error($id)) {
                throw new RuntimeException($id->get_error_message());
            }
            $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos133-' . $run]);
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

    public function testAnOverdueEventCarriesItsMeasuredDelayAndARepeatingOneItsRecurrence(): void
    {
        $late = $this->read('joos133_late', []);
        $repeat = $this->read('joos133_repeat', ['x']);

        self::assertSame(200, $late['status'], (string) json_encode($late['body']));
        $data = $late['body']['data'] ?? null;
        self::assertIsArray($data);
        self::assertTrue($data['overdue']);
        self::assertGreaterThanOrEqual(3600, $data['overdueBy']);
        self::assertLessThan(3700, $data['overdueBy']);
        self::assertNull($data['recurrence']);
        $repeating = $repeat['body']['data'] ?? null;
        self::assertIsArray($repeating);
        self::assertFalse($repeating['overdue']);
        self::assertSame(0, $repeating['overdueBy']);
        self::assertSame(['schedule' => 'hourly', 'interval' => 3600], $repeating['recurrence']);
    }

    public function testTheSameHookWithOtherArgumentsIsAnotherEventAndAnUnknownOneIsNotFound(): void
    {
        $two = $this->read('joos133_a', ['two']);
        $missing = $this->read('joos133_a', ['three']);

        self::assertSame(200, $two['status']);
        $data = $two['body']['data'] ?? null;
        self::assertIsArray($data);
        self::assertSame(['two'], $data['args']);
        self::assertSame(404, $missing['status']);
        self::assertSame('joos.schedule.event_not_found', $missing['body']['code'] ?? null);
    }

    public function testAnAnonymousCallerIsRefused(): void
    {
        self::assertSame(401, $this->get(self::GET . '?hook=joos133_late', null)['status']);
    }

    /**
     * @param list<mixed> $args
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function read(string $hook, array $args): array
    {
        $query = '?hook=' . $hook . '&' . http_build_query(['args' => $args]);

        return $this->get(self::GET . $query, self::$administrator);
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
