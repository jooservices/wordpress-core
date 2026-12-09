<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-143 on a disposable WordPress: a scoped token, used, refused and revoked.
 *
 * Every call is its own HTTP request, so the token travels the way an integration sends
 * it: an Authorization header on the wire. What the row holds and what the audit trail
 * holds are read in the site afterwards, because the one thing a token must never leave
 * behind is its plaintext.
 */
final class ScopedTokensTest extends TestCase
{
    private const ISSUE = '/wp-json/joos/v1/capabilities/token/issue/v1';

    private const REVOKE = '/wp-json/joos/v1/capabilities/token/revoke/v1';

    private const SETTINGS_GET = '/wp-json/joos/v1/capabilities/settings/get/v1?key=blogname';

    private const SETTINGS_SET = '/wp-json/joos/v1/capabilities/settings/set/v1';

    /** @var array{id: int, login: string, password: string} */
    private static array $administrator;

    private static string $baseUrl = '';

    public function testAC1AC2AC3AndAC4TheWholeLifeOfAToken(): void
    {
        // One test for the life of one token, because the acceptance criteria are stages
        // of that life: what issuing answers, what the token reaches, what it does not,
        // and what revoking it does. Running them apart would need four tokens and prove
        // less, since each stage is only interesting on the token the stage before made.
        $issued = $this->post(self::ISSUE, [
            'label' => 'The integration',
            'capabilities' => ['settings.get@v1'],
            'expires_in_days' => 30,
        ]);

        self::assertSame(200, $issued['status'], (string) json_encode($issued['body']));
        $token = self::member($issued, 'token');
        $id = self::member($issued, 'id');
        self::assertIsString($token);
        self::assertIsInt($id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        self::assertSame(['settings.get@v1'], self::member($issued, 'capabilities'));

        // AC1: the row holds the hash and the scope, and no column holds the token.
        $stored = $this->storedToken($id);
        self::assertSame(hash('sha256', $token), $stored['token_hash'] ?? null);
        self::assertSame('["settings.get@v1"]', $stored['scopes'] ?? null);
        self::assertSame((string) self::$administrator['id'], $stored['account_id'] ?? null);
        self::assertIsString($stored['expires_at'] ?? null);
        self::assertStringNotContainsString($token, (string) json_encode($stored));

        // AC2: the token reaches what it names, acting as the account it was issued for.
        $read = $this->withToken('GET', self::SETTINGS_GET, $token);
        self::assertSame(200, $read['status'], (string) json_encode($read['body']));
        self::assertSame('blogname', self::member($read, 'key'));

        // AC2: and nothing else, although the account itself may do it.
        $write = $this->withToken('POST', self::SETTINGS_SET, $token, ['key' => 'blogname', 'value' => 'Changed']);
        self::assertSame(403, $write['status'], (string) json_encode($write['body']));
        self::assertSame('joos.token.out_of_scope', $write['body']['code'] ?? null);
        $asTheAccount = $this->post(self::SETTINGS_SET, ['key' => 'blogname', 'value' => 'Changed']);
        self::assertSame(
            200,
            $asTheAccount['status'],
            'The account itself may write: ' . (string) json_encode($asTheAccount['body']),
        );

        // AC3: revoked, and then refused as a credential rather than as a scope.
        $revoked = $this->post(self::REVOKE, ['id' => $id]);
        self::assertSame(200, $revoked['status'], (string) json_encode($revoked['body']));
        self::assertTrue(self::member($revoked, 'revoked'));

        $afterward = $this->withToken('GET', self::SETTINGS_GET, $token);
        self::assertSame(401, $afterward['status'], (string) json_encode($afterward['body']));
        self::assertSame('joos.unauthenticated', $afterward['body']['code'] ?? null);

        // AC4: issuing, using and revoking are each in the audit trail, the use of the
        // token is recorded as the token mechanism, and no record holds the plaintext.
        $audit = $this->auditTrail();
        $capabilities = array_column($audit, 'capability');
        self::assertContains('token.issue@v1', $capabilities);
        self::assertContains('settings.get@v1', $capabilities);
        self::assertContains('token.revoke@v1', $capabilities);

        $byToken = array_values(array_filter(
            $audit,
            static fn (array $row): bool => ($row['capability'] ?? null) === 'settings.get@v1'
                && str_starts_with((string) ($row['actor'] ?? ''), 'token:'),
        ));
        self::assertNotSame([], $byToken, 'The use of a token is recorded as a token: ' . (string) json_encode($audit));
        self::assertSame('token:' . self::$administrator['id'], $byToken[0]['actor'] ?? null);
        self::assertStringNotContainsString($token, (string) json_encode($audit));
    }

    public function testATokenNobodyIssuedIsNotACredential(): void
    {
        $answer = $this->withToken('GET', self::SETTINGS_GET, str_repeat('f', 64));

        self::assertSame(401, $answer['status'], (string) json_encode($answer['body']));
        self::assertSame('joos.unauthenticated', $answer['body']['code'] ?? null);
    }

    public function testACapabilityThisInstallationDoesNotRegisterCannotBeScoped(): void
    {
        $refused = $this->post(self::ISSUE, ['label' => 'Wrong', 'capabilities' => ['nothing.here@v1']]);

        self::assertSame(422, $refused['status'], (string) json_encode($refused['body']));
        $errors = $refused['body']['errors'] ?? null;
        $first = is_array($errors) ? ($errors[0] ?? null) : null;

        self::assertSame('/capabilities/0', is_array($first) ? ($first['path'] ?? null) : null);
    }

    /**
     * One POST as the administrator of this test.
     *
     * @param array<string, mixed> $body
     * @return array{status: int, headers: array<string, string>, body: array<mixed>, raw: string}
     */
    private function post(string $path, array $body): array
    {
        $stream = fopen(self::$baseUrl . $path, 'r', false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", [
                'Accept: application/json, application/problem+json',
                'Content-Type: application/json',
                'Authorization: Basic ' . base64_encode(
                    self::$administrator['login'] . ':' . self::$administrator['password'],
                ),
            ]),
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
     * One request carrying a token instead of the administrator's password.
     *
     * @param array<string, mixed>|null $body
     * @return array{status: int, headers: array<string, string>, body: array<mixed>, raw: string}
     */
    private function withToken(string $method, string $path, string $token, ?array $body = null): array
    {
        $headers = ['Accept: application/json, application/problem+json', 'Authorization: Bearer ' . $token];
        $options = [
            'method' => $method,
            'header' => implode("\r\n", $body === null ? $headers : [...$headers, 'Content-Type: application/json']),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
        ];

        if ($body !== null) {
            $options['content'] = (string) json_encode($body, JSON_THROW_ON_ERROR);
        }

        $stream = fopen(self::$baseUrl . $path, 'r', false, stream_context_create(['http' => $options]));

        if ($stream === false) {
            throw new RuntimeException('The disposable site did not answer ' . $path . '.');
        }

        return self::answer($stream);
    }

    /**
     * The row the site holds for one token.
     *
     * @return array<string, string|null>
     */
    private function storedToken(int $id): array
    {
        /** @var array{row?: array<string, string|null>} $answer */
        $answer = Site::evaluate('$id = ' . var_export($id, true) . ";\n" . <<<'PHP'
            global $wpdb;
            $query = $wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'joos_tokens WHERE id = %d', $id);
            $row = $wpdb->get_row($query, ARRAY_A);
            joos_result(['row' => is_array($row) ? $row : []]);
            PHP);

        return $answer['row'] ?? [];
    }

    /**
     * The audit rows of this run, newest first.
     *
     * @return list<array<string, string|null>>
     */
    private function auditTrail(): array
    {
        /** @var array{rows?: list<array<string, string|null>>} $answer */
        $answer = Site::evaluate(<<<'PHP'
            global $wpdb;
            $rows = $wpdb->get_results(
                'SELECT actor, capability, result, context FROM ' . $wpdb->prefix
                . 'joos_audit ORDER BY id DESC LIMIT 50',
                ARRAY_A,
            );
            joos_result(['rows' => is_array($rows) ? $rows : []]);
            PHP);

        return $answer['rows'] ?? [];
    }

    /**
     * One member of the data an answer carries.
     *
     * @param array{status: int, headers: array<string, string>, body: array<mixed>, raw: string} $answer
     */
    private static function member(array $answer, string $name): mixed
    {
        $data = $answer['body']['data'] ?? null;

        return is_array($data) ? ($data[$name] ?? null) : null;
    }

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
            $login = 'joos143-admin-' . $run;
            $id = wp_insert_user([
                'user_login' => $login,
                'user_pass' => wp_generate_password(24),
                'user_email' => $login . '@example.test',
                'role' => 'administrator',
            ]);
            if (is_wp_error($id)) {
                throw new RuntimeException($id->get_error_message());
            }
            $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos143']);
            joos_result(['id' => $id, 'login' => $login, 'password' => $password[0]]);
            PHP);
        self::$administrator = $administrator;
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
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
