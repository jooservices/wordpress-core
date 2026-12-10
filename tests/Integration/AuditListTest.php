<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-198 on a disposable WordPress: audit.list@v1 reads the trail the pipeline writes.
 *
 * The rows are made by real calls and read back over REST, so what the capability
 * answers is compared with what the site itself did: the request id a response carried
 * must be the request id of the row, and the set of rows a walk visits must be the set
 * the table held when the walk began.
 */
final class AuditListTest extends TestCase
{
    private const ROUTE = '/wp-json/joos/v1/capabilities/audit/list/v1';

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
            // The trail is a Core table, and a site that was never activated has none: a
            // dispatch then swallows the failed write by design, and the trail under test
            // would be empty for a reason that has nothing to do with the capability.
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            $users = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos198-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos198']);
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

    public function testAC1ACallLeavesARowNewestFirstWithEveryMemberTheTrailRecorded(): void
    {
        $call = $this->get('/wp-json/joos/v1/capabilities/settings/get/v1?key=blogname', self::$administrator);
        self::assertSame(200, $call['status'], (string) json_encode($call['body']));
        $requestId = $call['headers']['x-request-id'] ?? null;
        self::assertIsString($requestId);

        $page = $this->page('pageSize=100', self::$administrator);
        $items = $this->items($page);
        $row = $this->rowOf($items, $requestId);

        self::assertSame('settings.get@v1', $row['capability'] ?? null);
        self::assertSame('ok', $row['result'] ?? null);
        self::assertStringEndsWith(':' . self::$administrator['id'], $this->text($row, 'actor'));
        self::assertIsInt($row['duration_ms'] ?? null);
        self::assertIsInt($row['id'] ?? null);
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            $this->text($row, 'created_at'),
        );
        // What was asked is there, as the JSON that was recorded.
        $context = $row['context'] ?? null;
        self::assertIsArray($context);
        self::assertSame('blogname', $context['key'] ?? null);

        $ids = $this->ids($items);
        $newestFirst = $ids;
        rsort($newestFirst);
        self::assertSame($newestFirst, $ids, 'The page is not newest first.');
    }

    public function testAC2AWalkReachesEveryRowThatExistedWhenItBeganExactlyOnceWhileNewRowsArrive(): void
    {
        // Every request below writes its own row, so the trail grows while it is walked
        // and the boundary has to hold: the walk starts at the newest row it saw and
        // must never meet one that arrived after it, nor miss or repeat one before.
        // Enough rows for several pages, made by real calls rather than inserted.
        for ($call = 0; $call < 6; ++$call) {
            $made = $this->get('/wp-json/joos/v1/capabilities/settings/get/v1?key=blogname', self::$administrator);
            self::assertSame(200, $made['status'], (string) json_encode($made['body']));
        }

        $first = $this->page('pageSize=2', self::$administrator);
        $top = $this->ids($this->items($first))[0];
        $expected = Site::evaluate(
            '$top = ' . var_export($top, true) . ";\n"
            . <<<'PHP'
            global $wpdb;
            joos_result(['ids' => array_map('intval', $wpdb->get_col(
                $wpdb->prepare("SELECT id FROM {$wpdb->prefix}joos_audit WHERE id <= %d ORDER BY id DESC", $top),
            ))]);
            PHP,
        )['ids'];
        self::assertIsArray($expected);
        self::assertGreaterThan(6, count($expected), 'There was not enough trail to walk.');

        $seen = [];
        $query = 'pageSize=2';
        $pages = 0;

        do {
            $answer = $pages === 0 ? $first : $this->page($query, self::$administrator);

            $seen = [...$seen, ...$this->ids($this->items($answer))];
            $cursor = $this->next($answer);
            $query = 'pageSize=2&cursor=' . rawurlencode((string) $cursor);
            ++$pages;
        } while (is_string($cursor) && $pages < count($expected) + 2);

        self::assertNull($cursor, 'The walk did not finish.');
        self::assertSame($expected, $seen);
    }

    public function testAC3EachFilterNarrowsTheAnswerAndTogetherTheyNarrowItFurther(): void
    {
        $get = $this->get('/wp-json/joos/v1/capabilities/settings/get/v1?key=blogname', self::$administrator);
        $read = $this->get('/wp-json/joos/v1/capabilities/settings/list/v1', self::$administrator);
        $getId = $get['headers']['x-request-id'] ?? '';
        $listId = $read['headers']['x-request-id'] ?? '';
        self::assertNotSame('', $getId);
        self::assertNotSame('', $listId);

        $byCapability = $this->items($this->page('capability=settings.list%40v1&pageSize=100', self::$administrator));
        self::assertNotSame([], $byCapability);
        self::assertSame(['settings.list@v1'], array_values(array_unique($this->column($byCapability, 'capability'))));
        self::assertContains($listId, $this->column($byCapability, 'request_id'));
        self::assertNotContains($getId, $this->column($byCapability, 'request_id'));

        $byRequest = $this->items($this->page('request_id=' . rawurlencode($getId), self::$administrator));
        self::assertCount(1, $byRequest);
        self::assertSame('settings.get@v1', $byRequest[0]['capability'] ?? null);

        $actor = $this->text($byRequest[0], 'actor');
        $byActor = $this->items($this->page('actor=' . rawurlencode($actor) . '&pageSize=100', self::$administrator));
        self::assertNotSame([], $byActor);
        self::assertSame([$actor], array_values(array_unique($this->column($byActor, 'actor'))));

        // Together they narrow further: that request did not run the other capability.
        $disjoint = $this->items($this->page(
            'request_id=' . rawurlencode($getId) . '&capability=settings.list%40v1',
            self::$administrator,
        ));
        self::assertSame([], $disjoint);

        $both = $this->items($this->page(
            'request_id=' . rawurlencode($getId) . '&capability=settings.get%40v1&actor=' . rawurlencode($actor),
            self::$administrator,
        ));
        self::assertCount(1, $both);
    }

    public function testAC3AFilterThatIsEmptyIsRefusedByValidationRatherThanIgnored(): void
    {
        $refused = $this->get(self::ROUTE . '?actor=', self::$administrator);

        self::assertSame(422, $refused['status'], (string) json_encode($refused['body']));
        self::assertSame('joos.validation_failed', $refused['body']['code'] ?? null);
    }

    public function testAC4ACallerWhoMayNotAdministerTheSiteIsRefused(): void
    {
        $refused = $this->get(self::ROUTE, self::$subscriber);

        self::assertSame(403, $refused['status'], (string) json_encode($refused['body']));
        self::assertSame('joos.forbidden', $refused['body']['code'] ?? null);
    }

    public function testAC4TheCapabilityIsRegisteredAsAnAbilityTooAndNotOnlyOverRest(): void
    {
        /** @var list<string> $abilities */
        $abilities = require dirname(__DIR__, 2) . '/contracts/registered-abilities.php';

        self::assertContains('audit.list@v1', $abilities);
    }

    /**
     * @param array{id: int, login: string, password: string} $as
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function page(string $query, array $as): array
    {
        $answer = $this->get(self::ROUTE . '?' . $query, $as);
        self::assertSame(200, $answer['status'], (string) json_encode($answer['body']));

        return $answer;
    }

    /**
     * @param array{status: int, headers: array<string, string>, body: array<mixed>} $answer
     * @return list<array<string, mixed>>
     */
    private function items(array $answer): array
    {
        $data = $answer['body']['data'] ?? null;
        self::assertIsArray($data);
        $items = $data['items'] ?? null;
        self::assertIsArray($items);
        $rows = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            $named = [];

            foreach ($item as $member => $value) {
                $named[(string) $member] = $value;
            }

            $rows[] = $named;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $member): string
    {
        $value = $row[$member] ?? null;
        self::assertIsString($value, 'The row has no text member ' . $member . '.');

        return $value;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<string>
     */
    private function column(array $items, string $member): array
    {
        return array_map(fn (array $item): string => $this->text($item, $member), $items);
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<int>
     */
    private function ids(array $items): array
    {
        return array_map(static function (array $item): int {
            $id = $item['id'] ?? null;
            self::assertIsInt($id);

            return $id;
        }, $items);
    }

    /**
     * @param array{status: int, headers: array<string, string>, body: array<mixed>} $answer
     */
    private function next(array $answer): ?string
    {
        $data = $answer['body']['data'] ?? null;
        self::assertIsArray($data);
        self::assertArrayHasKey('next', $data);
        $next = $data['next'];
        self::assertTrue($next === null || is_string($next));

        return $next;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array<string, mixed>
     */
    private function rowOf(array $items, string $requestId): array
    {
        foreach ($items as $item) {
            if (($item['request_id'] ?? null) === $requestId) {
                return $item;
            }
        }

        self::fail('The trail holds no row for request ' . $requestId . '.');
    }

    /**
     * @param array{id: int, login: string, password: string} $as
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function get(string $path, array $as): array
    {
        $headers = [
            'Accept: application/json, application/problem+json',
            'Authorization: Basic ' . base64_encode($as['login'] . ':' . $as['password']),
        ];
        $stream = fopen(self::$baseUrl . $path, 'r', false, stream_context_create(['http' => [
            'method' => 'GET',
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
            'header' => implode("\r\n", $headers),
        ]]));

        if ($stream === false) {
            throw new RuntimeException('The disposable site did not answer ' . $path . '.');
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
