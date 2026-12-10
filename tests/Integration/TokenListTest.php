<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-199 on a disposable WordPress: token.list@v1 shows what was handed out.
 *
 * Tokens are made by the real issue operation and read back over REST, so what the list
 * answers is compared with what the site did. The two things a list of credentials must
 * get right are proved against the bytes on the wire, not against the answered fields:
 * the plaintext of a known token and its sha256 are searched for in the raw response.
 */
final class TokenListTest extends TestCase
{
    private const LIST = '/wp-json/joos/v1/capabilities/token/list/v1';

    private const ISSUE = '/wp-json/joos/v1/capabilities/token/issue/v1';

    private const REVOKE = '/wp-json/joos/v1/capabilities/token/revoke/v1';

    private const SETTINGS_GET = '/wp-json/joos/v1/capabilities/settings/get/v1?key=blogname';

    /** @var array{id: int, login: string, password: string} */
    private static array $administrator;

    /** @var array{id: int, login: string, password: string} */
    private static array $member;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$baseUrl = 'http://127.0.0.1:' . self::port();

        $run = bin2hex(random_bytes(4));
        /** @var array{administrator: array{id: int, login: string, password: string}, member: array{id: int, login: string, password: string}} $users */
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
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            $users = [];
            foreach (['administrator' => 'administrator', 'member' => 'subscriber'] as $name => $role) {
                $login = 'joos199-' . $name . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos199']);
                $users[$name] = ['id' => $id, 'login' => $login, 'password' => $password[0]];
            }
            joos_result($users);
            PHP,
        );
        self::$administrator = $users['administrator'];
        self::$member = $users['member'];
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAC1AndAC2ATokenIsListedWithEveryMemberAndNeitherItNorItsHashIsOnTheWire(): void
    {
        $issued = $this->issueFor(self::$administrator, 'The listed one', ['settings.get@v1'], 30);
        $listed = $this->list(self::$administrator, 'pageSize=100');

        $row = $this->rowOf($listed, $issued['id']);
        self::assertSame('The listed one', $row['label'] ?? null);
        self::assertSame(self::$administrator['id'], $row['account_id'] ?? null);
        self::assertSame(['settings.get@v1'], $row['capabilities'] ?? null);
        self::assertIsString($row['expires_at'] ?? null);
        self::assertIsString($row['created_at'] ?? null);
        // The members are there to be read as null: ?? would hide the difference between
        // null and absent.
        self::assertArrayHasKey('last_used_at', $row);
        self::assertNull($row['last_used_at']);
        self::assertArrayHasKey('revoked_at', $row);
        self::assertNull($row['revoked_at']);
        self::assertArrayHasKey('revoked', $row);
        self::assertFalse($row['revoked']);

        // AC2: asserted two ways. The fields the answer carries are exactly the screen's,
        // and the bytes of the response hold neither the token nor its sha256.
        self::assertSame(
            [
                'account_id',
                'capabilities',
                'created_at',
                'expires_at',
                'id',
                'label',
                'last_used_at',
                'revoked',
                'revoked_at',
            ],
            $this->sorted(array_keys($row)),
        );
        self::assertStringNotContainsString($issued['token'], $listed['raw']);
        self::assertStringNotContainsString(hash('sha256', $issued['token']), $listed['raw']);
        self::assertStringNotContainsString('token_hash', $listed['raw']);
        // The stored row does hold the hash, so a scan that found nothing proves the list
        // left it out and not that it was never there.
        self::assertSame(hash('sha256', $issued['token']), $this->storedHash($issued['id']));
    }

    public function testAC1ALastUseShowsAfterTheTokenAuthenticatesARequest(): void
    {
        $issued = $this->issueFor(self::$administrator, 'The used one', ['settings.get@v1'], 30);
        $before = $this->rowOf($this->list(self::$administrator, 'pageSize=100'), $issued['id']);
        self::assertArrayHasKey('last_used_at', $before);
        self::assertNull($before['last_used_at']);

        $use = $this->request('GET', self::SETTINGS_GET, null, $issued['token']);
        self::assertSame(200, $use['status'], $use['raw']);

        $after = $this->rowOf($this->list(self::$administrator, 'pageSize=100'), $issued['id']);
        self::assertIsString($after['last_used_at'] ?? null);
    }

    public function testAC3ACallerWhoMayNotManageTheSiteSeesOnlyItsOwnTokensAndAnAdministratorSeesAll(): void
    {
        $others = $this->issueFor(self::$administrator, 'The administrator token', ['settings.get@v1'], 30);
        $own = $this->issueForMember('The member token');

        $asMember = $this->list(self::$member, 'pageSize=100');
        $memberRows = $this->items($asMember);
        self::assertNotSame([], $memberRows);

        foreach ($memberRows as $row) {
            self::assertSame(
                self::$member['id'],
                $row['account_id'] ?? null,
                'The member was shown a token of another account.',
            );
        }

        self::assertContains($own['id'], $this->ids($memberRows));
        self::assertNotContains($others['id'], $this->ids($memberRows));
        self::assertStringNotContainsString($others['token'], $asMember['raw']);
        self::assertStringNotContainsString($own['token'], $asMember['raw']);

        $asAdministrator = $this->ids($this->items($this->list(self::$administrator, 'pageSize=100')));
        self::assertContains($own['id'], $asAdministrator);
        self::assertContains($others['id'], $asAdministrator);
    }

    public function testAC4ARevokedTokenIsStillListedWithItsRevocationTimeNewestFirst(): void
    {
        $first = $this->issueFor(self::$administrator, 'Soon revoked', ['settings.get@v1'], 30);
        $second = $this->issueFor(self::$administrator, 'Issued after', ['settings.get@v1'], 30);

        $revoked = $this->request('POST', self::REVOKE, self::$administrator, null, ['id' => $first['id']]);
        self::assertSame(200, $revoked['status'], $revoked['raw']);

        $rows = $this->items($this->list(self::$administrator, 'pageSize=100'));
        $row = $this->rowOf(['items' => $rows], $first['id']);
        self::assertTrue($row['revoked'] ?? null);
        self::assertIsString($row['revoked_at'] ?? null);

        $ids = $this->ids($rows);
        self::assertLessThan(
            (int) array_search($first['id'], $ids, true),
            (int) array_search($second['id'], $ids, true),
            'The token issued later is not listed first.',
        );
        $newestFirst = $ids;
        rsort($newestFirst);
        self::assertSame($newestFirst, $ids);
    }

    public function testAC4AWalkReachesEveryTokenOfTheCallerExactlyOnce(): void
    {
        for ($made = 0; $made < 4; ++$made) {
            $this->issueFor(self::$administrator, 'Walk ' . $made, ['settings.get@v1'], 30);
        }

        // What the table holds, not what one page of it shows: a site that earlier runs
        // left tokens on holds more than a page of 100, and a baseline cut at one page
        // would fail a walk that was right.
        $everything = $this->allTokenIds();
        self::assertGreaterThan(3, count($everything));

        $seen = [];
        $query = 'pageSize=2';
        $pages = 0;

        do {
            $answer = $this->list(self::$administrator, $query);
            $seen = [...$seen, ...$this->ids($this->items($answer))];
            $cursor = $this->next($answer);
            $query = 'pageSize=2&cursor=' . rawurlencode((string) $cursor);
            ++$pages;
        } while ($cursor !== null && $pages < count($everything) + 2);

        self::assertNull($cursor, 'The walk did not finish.');
        self::assertSame($everything, $seen);
    }

    public function testACallerWhoProvedNothingIsRefused(): void
    {
        $refused = $this->request('GET', self::LIST, null, null);

        self::assertSame(401, $refused['status'], $refused['raw']);
    }

    /**
     * A token issued by the caller named.
     *
     * @param array{id: int, login: string, password: string} $user
     * @param list<string> $capabilities
     * @return array{id: int, token: string}
     */
    private function issueFor(array $user, string $label, array $capabilities, int $days): array
    {
        $issued = $this->request('POST', self::ISSUE, $user, null, [
            'label' => $label,
            'capabilities' => $capabilities,
            'expires_in_days' => $days,
        ]);
        self::assertSame(200, $issued['status'], $issued['raw']);
        $data = $issued['body']['data'] ?? null;
        self::assertIsArray($data);
        $id = $data['id'] ?? null;
        $token = $data['token'] ?? null;
        self::assertIsInt($id);
        self::assertIsString($token);

        return ['id' => $id, 'token' => $token];
    }

    /**
     * A token for the member, who may not issue one. The right to manage the site is
     * granted for the one issue and taken away again, so the token is made by the real
     * operation and the member afterwards holds a token and no administrative right.
     *
     * @return array{id: int, token: string}
     */
    private function issueForMember(string $label): array
    {
        $this->setMemberMayManage(true);

        try {
            return $this->issueFor(self::$member, $label, ['settings.get@v1'], 30);
        } finally {
            $this->setMemberMayManage(false);
        }
    }

    private function setMemberMayManage(bool $may): void
    {
        Site::evaluate(
            '$id = ' . var_export(self::$member['id'], true) . ';$may = ' . var_export($may, true) . ";\n"
            . <<<'PHP'
            $user = new WP_User($id);
            if ($may) {
                $user->add_cap('manage_options');
            } else {
                $user->remove_cap('manage_options');
            }
            joos_result(['manage' => user_can($id, 'manage_options')]);
            PHP,
        );
    }

    /**
     * The id of every token on the site, newest first, read from the table.
     *
     * @return list<int>
     */
    private function allTokenIds(): array
    {
        /** @var array{ids?: list<int|string>} $answer */
        $answer = Site::evaluate(<<<'PHP'
            global $wpdb;
            $table = $wpdb->prefix . 'joos_tokens';
            $ids = $wpdb->get_col('SELECT id FROM ' . $table . ' ORDER BY id DESC');
            joos_result(['ids' => array_map('intval', $ids)]);
            PHP);

        return array_map('intval', $answer['ids'] ?? []);
    }

    private function storedHash(int $id): ?string
    {
        /** @var array{hash?: string|null} $answer */
        $answer = Site::evaluate('$id = ' . var_export($id, true) . ";\n" . <<<'PHP'
            global $wpdb;
            $table = $wpdb->prefix . 'joos_tokens';
            $hash = $wpdb->get_var($wpdb->prepare('SELECT token_hash FROM ' . $table . ' WHERE id = %d', $id));
            joos_result(['hash' => $hash]);
            PHP);

        return $answer['hash'] ?? null;
    }

    /**
     * @param array{id: int, login: string, password: string} $as
     * @return array{status: int, body: array<mixed>, raw: string}
     */
    private function list(array $as, string $query): array
    {
        $answer = $this->request('GET', self::LIST . '?' . $query, $as, null);
        self::assertSame(200, $answer['status'], $answer['raw']);

        return $answer;
    }

    /**
     * @param array{status?: int, body?: array<mixed>, raw?: string, items?: list<array<string, mixed>>} $answer
     * @return list<array<string, mixed>>
     */
    private function items(array $answer): array
    {
        if (isset($answer['items'])) {
            return $answer['items'];
        }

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
     * @param list<array<string, mixed>> $rows
     * @return list<int>
     */
    private function ids(array $rows): array
    {
        return array_map(static function (array $row): int {
            $id = $row['id'] ?? null;
            self::assertIsInt($id);

            return $id;
        }, $rows);
    }

    /**
     * @param array{status?: int, body?: array<mixed>, raw?: string, items?: list<array<string, mixed>>} $answer
     * @return array<string, mixed>
     */
    private function rowOf(array $answer, int $id): array
    {
        foreach ($this->items($answer) as $row) {
            if (($row['id'] ?? null) === $id) {
                return $row;
            }
        }

        self::fail('The list holds no token ' . $id . '.');
    }

    /**
     * @param array{status: int, body: array<mixed>, raw: string} $answer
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
     * @param list<int|string> $names
     * @return list<int|string>
     */
    private function sorted(array $names): array
    {
        sort($names);

        return $names;
    }

    /**
     * One request, as a user with a password, as a bearer token, or as nobody.
     *
     * @param array{id: int, login: string, password: string}|null $user
     * @param array<string, mixed>|null $body
     * @return array{status: int, body: array<mixed>, raw: string}
     */
    private function request(string $method, string $path, ?array $user, ?string $token, ?array $body = null): array
    {
        $headers = ['Accept: application/json, application/problem+json'];

        if ($user !== null) {
            $headers[] = 'Authorization: Basic ' . base64_encode($user['login'] . ':' . $user['password']);
        } elseif ($token !== null) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $options = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30];

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $options['content'] = (string) json_encode($body, JSON_THROW_ON_ERROR);
        }

        $options['header'] = implode("\r\n", $headers);
        $stream = fopen(self::$baseUrl . $path, 'r', false, stream_context_create(['http' => $options]));

        if ($stream === false) {
            throw new RuntimeException('The disposable site did not answer ' . $path . '.');
        }

        $raw = (string) stream_get_contents($stream);
        $wrapper = stream_get_meta_data($stream)['wrapper_data'] ?? [];
        fclose($stream);
        $status = 0;

        foreach (is_array($wrapper) ? $wrapper : [] as $line) {
            if (is_string($line) && preg_match('#^HTTP/\S+ (\d{3})#', $line, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        $decoded = json_decode($raw, true);

        return ['status' => $status, 'body' => is_array($decoded) ? $decoded : [], 'raw' => $raw];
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
