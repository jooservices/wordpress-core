<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-134 on a disposable WordPress: schedule.create@v1, schedule.update@v1 and
 * schedule.delete@v1 go through the cron functions. The cron array is read back on
 * its own after each call. Two events on one hook stay distinct, a duplicate is
 * refused, and each call is audited under the policy the contract declares.
 */
final class ScheduleWriteTest extends TestCase
{
    private const CREATE = '/wp-json/joos/v1/capabilities/schedule/create/v1';

    private const UPDATE = '/wp-json/joos/v1/capabilities/schedule/update/v1';

    private const DELETE = '/wp-json/joos/v1/capabilities/schedule/delete/v1';

    /** @var array{id: int, login: string, password: string} */
    private static array $administrator;

    /** @var array{id: int, login: string, password: string} */
    private static array $subscriber;

    private static string $baseUrl = '';

    private static string $run = '';

    private static int $soon = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$baseUrl = 'http://127.0.0.1:' . self::port();
        self::$run = bin2hex(random_bytes(4));
        self::$soon = time() + 86_400;

        /** @var array{administrator: array{id: int, login: string, password: string}, subscriber: array{id: int, login: string, password: string}} $users */
        $users = Site::evaluate(
            '$run = ' . var_export(self::$run, true) . ";\n" . <<<'PHP'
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
                $login = 'joos134-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos134']);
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

    public function testASingleEventIsScheduledRescheduledAndDeletedInTheCronArray(): void
    {
        $hook = 'joos134_life_' . self::$run;
        $later = self::$soon + 7_200;

        $created = $this->call(self::CREATE, [
            'hook' => $hook,
            'args' => ['once'],
            'nextRun' => self::$soon,
            'recurrence' => null,
        ]);
        self::assertSame(200, $created['status'], (string) json_encode($created['body']));
        self::assertSame($this->view($hook, ['once'], self::$soon, null), $created['body']['data'] ?? null);
        self::assertSame([$this->cronEvent(self::$soon, ['once'], false, null)], $this->stored($hook));
        $this->assertAudited($created, 'schedule.create@v1', 'ok', $hook, self::$administrator['id']);

        $same = $this->call(self::UPDATE, [
            'hook' => $hook,
            'args' => ['once'],
            'nextRun' => self::$soon,
            'recurrence' => null,
        ]);
        self::assertSame(200, $same['status'], (string) json_encode($same['body']));
        self::assertSame([$this->cronEvent(self::$soon, ['once'], false, null)], $this->stored($hook));

        $moved = $this->call(self::UPDATE, [
            'hook' => $hook,
            'args' => ['once'],
            'nextRun' => $later,
            'recurrence' => 'hourly',
        ]);
        self::assertSame(200, $moved['status'], (string) json_encode($moved['body']));
        self::assertSame(
            $this->view($hook, ['once'], $later, ['schedule' => 'hourly', 'interval' => 3600]),
            $moved['body']['data'] ?? null,
        );
        self::assertSame([$this->cronEvent($later, ['once'], 'hourly', 3600)], $this->stored($hook));
        $this->assertAudited($moved, 'schedule.update@v1', 'ok', $hook, self::$administrator['id']);

        $deleted = $this->call(self::DELETE, ['hook' => $hook, 'args' => ['once']]);
        self::assertSame(200, $deleted['status'], (string) json_encode($deleted['body']));
        self::assertSame(
            ['hook' => $hook, 'args' => ['once'], 'deleted' => true],
            $deleted['body']['data'] ?? null,
        );
        self::assertSame([], $this->stored($hook));
        $this->assertAudited($deleted, 'schedule.delete@v1', 'ok', $hook, self::$administrator['id']);
    }

    public function testADuplicateIsRefusedAndTheCronArrayIsUnchanged(): void
    {
        $hook = 'joos134_dup_' . self::$run;
        $this->call(self::CREATE, [
            'hook' => $hook,
            'args' => ['once'],
            'nextRun' => self::$soon,
            'recurrence' => 'hourly',
        ]);

        $again = $this->call(self::CREATE, [
            'hook' => $hook,
            'args' => ['once'],
            'nextRun' => self::$soon + 7_200,
            'recurrence' => 'hourly',
        ]);
        $stillThere = $this->call(self::CREATE, [
            'hook' => $hook,
            'args' => ['once'],
            'nextRun' => self::$soon + 7_200,
            'recurrence' => 'joos134_custom_' . self::$run,
        ]);

        self::assertSame(409, $again['status']);
        self::assertSame('joos.conflict', $again['body']['code'] ?? null);
        self::assertSame(409, $stillThere['status']);
        self::assertSame('joos.conflict', $stillThere['body']['code'] ?? null);
        self::assertSame([$this->cronEvent(self::$soon, ['once'], 'hourly', 3600)], $this->stored($hook));
        $this->assertAudited($again, 'schedule.create@v1', 'joos.conflict', $hook, self::$administrator['id']);
    }

    public function testTheSameHookWithDifferentArgumentsAreNotConfused(): void
    {
        $hook = 'joos134_pair_' . self::$run;
        $alpha = self::$soon;
        $beta = self::$soon + 3_600;
        $moved = self::$soon + 86_400;

        $this->call(self::CREATE, [
            'hook' => $hook,
            'args' => ['alpha'],
            'nextRun' => $alpha,
            'recurrence' => null,
        ]);
        $this->call(self::CREATE, [
            'hook' => $hook,
            'args' => ['beta'],
            'nextRun' => $beta,
            'recurrence' => 'hourly',
        ]);

        $updated = $this->call(self::UPDATE, [
            'hook' => $hook,
            'args' => ['alpha'],
            'nextRun' => $moved,
            'recurrence' => 'daily',
        ]);
        self::assertSame(200, $updated['status'], (string) json_encode($updated['body']));
        self::assertEqualsCanonicalizing(
            [
                $this->cronEvent($moved, ['alpha'], 'daily', 86_400),
                $this->cronEvent($beta, ['beta'], 'hourly', 3600),
            ],
            $this->stored($hook),
        );

        $deleted = $this->call(self::DELETE, ['hook' => $hook, 'args' => ['beta']]);
        self::assertSame(200, $deleted['status'], (string) json_encode($deleted['body']));
        self::assertSame([$this->cronEvent($moved, ['alpha'], 'daily', 86_400)], $this->stored($hook));
    }

    public function testArgumentTypesStayDistinctSoOneHookIsTwoEvents(): void
    {
        $hook = 'joos134_types_' . self::$run;
        $number = $this->call(self::CREATE, [
            'hook' => $hook,
            'args' => [1],
            'nextRun' => self::$soon,
            'recurrence' => null,
        ]);
        $text = $this->call(self::CREATE, [
            'hook' => $hook,
            'args' => ['1'],
            'nextRun' => self::$soon + 7_200,
            'recurrence' => null,
        ]);

        self::assertSame(200, $number['status'], (string) json_encode($number['body']));
        self::assertSame(200, $text['status'], (string) json_encode($text['body']));
        $numberData = $number['body']['data'] ?? null;
        $textData = $text['body']['data'] ?? null;
        self::assertIsArray($numberData);
        self::assertIsArray($textData);
        self::assertSame([1], $numberData['args'] ?? null);
        self::assertSame(['1'], $textData['args'] ?? null);
        self::assertEqualsCanonicalizing(
            [
                $this->cronEvent(self::$soon, [1], false, null),
                $this->cronEvent(self::$soon + 7_200, ['1'], false, null),
            ],
            $this->stored($hook),
        );

        $this->call(self::DELETE, ['hook' => $hook, 'args' => [1]]);

        self::assertSame(
            [$this->cronEvent(self::$soon + 7_200, ['1'], false, null)],
            $this->stored($hook),
        );
    }

    public function testAnUnknownScheduleIsRefusedAndNoIntervalIsRegistered(): void
    {
        $hook = 'joos134_custom_hook_' . self::$run;
        $name = 'joos134_custom_' . self::$run;

        $refused = $this->call(self::CREATE, [
            'hook' => $hook,
            'nextRun' => self::$soon,
            'recurrence' => $name,
        ]);

        self::assertSame(422, $refused['status']);
        self::assertSame('joos.validation_failed', $refused['body']['code'] ?? null);
        self::assertSame([], $this->stored($hook));
        self::assertNotContains($name, $this->scheduleNames());
    }

    public function testAMissingEventIsNotFoundAndTheCronArrayIsUnchanged(): void
    {
        $hook = 'joos134_missing_' . self::$run;

        $updated = $this->call(self::UPDATE, [
            'hook' => $hook,
            'nextRun' => self::$soon,
            'recurrence' => 'joos134_custom_' . self::$run,
        ]);
        $deleted = $this->call(self::DELETE, ['hook' => $hook, 'args' => ['gone']]);

        self::assertSame(404, $updated['status']);
        self::assertSame('joos.schedule.event_not_found', $updated['body']['code'] ?? null);
        self::assertSame(404, $deleted['status']);
        self::assertSame('joos.schedule.event_not_found', $deleted['body']['code'] ?? null);
        self::assertSame([], $this->stored($hook));
    }

    public function testTheDeclaredPolicyIsRequiredAndTheRefusalIsAudited(): void
    {
        $hook = 'joos134_policy_' . self::$run;
        $body = ['hook' => $hook, 'args' => ['secret-schedule'], 'nextRun' => self::$soon, 'recurrence' => null];
        $refused = $this->call(self::CREATE, $body, self::$subscriber);

        foreach (
            [
                $refused,
                $this->call(self::UPDATE, $body, self::$subscriber),
                $this->call(self::DELETE, ['hook' => $hook, 'args' => ['secret-schedule']], self::$subscriber),
            ] as $answer
        ) {
            self::assertSame(403, $answer['status']);
            self::assertSame('joos.forbidden', $answer['body']['code'] ?? null);
            self::assertArrayNotHasKey('data', $answer['body']);
        }

        self::assertSame([], $this->stored($hook));
        $this->assertAudited($refused, 'schedule.create@v1', 'joos.forbidden', $hook, self::$subscriber['id']);

        foreach ([self::CREATE, self::UPDATE, self::DELETE] as $path) {
            self::assertSame(401, $this->request('POST', $path, null, $body)['status']);
        }
    }

    /**
     * @param list<mixed> $args
     * @param array{schedule: string, interval: int}|null $recurrence
     * @return array<string, mixed>
     */
    private function view(string $hook, array $args, int $nextRun, ?array $recurrence): array
    {
        return [
            'hook' => $hook,
            'args' => $args,
            'nextRun' => $nextRun,
            'recurrence' => $recurrence,
            'overdue' => false,
            'overdueBy' => 0,
        ];
    }

    /**
     * One event as the cron array itself records it, including WordPress's own key.
     *
     * @param list<mixed> $args
     * @return array{timestamp: int, args: array<mixed>, schedule: mixed, interval: mixed, signature: string}
     */
    private function cronEvent(int $timestamp, array $args, mixed $schedule, mixed $interval): array
    {
        return [
            'timestamp' => $timestamp,
            'args' => $args,
            'schedule' => $schedule,
            'interval' => $interval,
            'signature' => md5(serialize($args)),
        ];
    }

    /**
     * The events WordPress stored for this hook, read from the cron array itself.
     *
     * @return list<array<string, mixed>>
     */
    private function stored(string $hook): array
    {
        $answer = Site::evaluate(
            '$hook = ' . var_export($hook, true) . ";\n" . <<<'PHP'
            $cron = _get_cron_array();
            $events = [];
            foreach (is_array($cron) ? $cron : [] as $timestamp => $hooks) {
                if (!is_int($timestamp) || !isset($hooks[$hook]) || !is_array($hooks[$hook])) {
                    continue;
                }
                foreach ($hooks[$hook] as $signature => $entry) {
                    $entry = is_array($entry) ? $entry : [];
                    $events[] = [
                        'timestamp' => $timestamp,
                        'args' => $entry['args'] ?? null,
                        'schedule' => array_key_exists('schedule', $entry) ? $entry['schedule'] : null,
                        'interval' => $entry['interval'] ?? null,
                        'signature' => (string) $signature,
                    ];
                }
            }
            joos_result(['events' => $events]);
            PHP,
        );
        $events = $answer['events'] ?? null;
        self::assertIsArray($events);

        $rows = [];

        foreach ($events as $event) {
            self::assertIsArray($event);
            $row = [];

            foreach ($event as $name => $value) {
                $row[(string) $name] = $value;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function scheduleNames(): array
    {
        $answer = Site::evaluate("joos_result(['names' => array_keys(wp_get_schedules())]);");
        $names = $answer['names'] ?? null;
        self::assertIsArray($names);

        $list = [];

        foreach ($names as $name) {
            self::assertIsString($name);
            $list[] = $name;
        }

        return $list;
    }

    /**
     * @param array{status: int, headers: array<string, string>, body: array<mixed>} $response
     */
    private function assertAudited(
        array $response,
        string $capability,
        string $result,
        string $hook,
        int $userId,
    ): void {
        $requestId = self::requestId($response);
        $rows = Site::evaluate(self::readRows($requestId));
        $found = $rows['rows'] ?? null;
        self::assertIsArray($found);
        self::assertCount(1, $found);
        $row = $found[0];
        self::assertIsArray($row);
        self::assertSame($capability, $row['capability']);
        self::assertSame($result, $row['result']);
        self::assertSame($requestId, $row['request_id']);
        self::assertSame('application_password:' . $userId, $row['actor']);
        $context = $row['context'] ?? null;
        self::assertIsString($context);
        self::assertStringContainsString($hook, $context);
        self::assertIsNumeric($row['duration_ms'] ?? null);
        self::assertGreaterThanOrEqual(0, (int) $row['duration_ms']);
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
     * @param array<string, mixed>|null $body
     * @param array{id: int, login: string, password: string}|null $as
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function call(string $path, ?array $body = null, ?array $as = null): array
    {
        return $this->request('POST', $path, $as ?? self::$administrator, $body);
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
