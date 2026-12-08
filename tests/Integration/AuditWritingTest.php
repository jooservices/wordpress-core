<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-107 on a disposable WordPress: a capability dispatched over REST leaves one row
 * in joos_audit with the caller, the request id and the duration, carrying no secret,
 * and a site whose audit table is gone still answers.
 */
final class AuditWritingTest extends TestCase
{
    private const ROUTE = '/wp-json/joos/v1/capabilities/settings/get/v1';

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
            require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            $login = 'joos107-admin-' . $run;
            $id = wp_insert_user([
                'user_login' => $login,
                'user_pass' => wp_generate_password(24),
                'user_email' => $login . '@example.test',
                'role' => 'administrator',
            ]);
            if (is_wp_error($id)) {
                throw new RuntimeException($id->get_error_message());
            }
            $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos107-' . $run]);
            joos_result(['id' => $id, 'login' => $login, 'password' => $password[0]]);
            PHP);
        self::$administrator = $administrator;
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testOneDispatchLeavesOneRowWithItsCallerRequestIdAndDuration(): void
    {
        $response = $this->get(self::ROUTE . '?key=blogname');
        self::assertSame(200, $response['status'], (string) json_encode($response['body']));
        $requestId = self::requestId($response);

        $rows = Site::evaluate(self::readRows($requestId));
        $found = $rows['rows'] ?? null;

        self::assertIsArray($found);
        self::assertCount(1, $found);
        $row = $found[0];
        self::assertIsArray($row);
        self::assertSame('settings.get@v1', $row['capability']);
        self::assertSame('ok', $row['result']);
        self::assertSame($requestId, $row['request_id']);
        self::assertSame('application_password:' . self::$administrator['id'], $row['actor']);
        $context = $row['context'] ?? null;
        self::assertIsString($context);
        self::assertStringContainsString('blogname', $context);
        // The duration is whatever the dispatch took; what matters is that it is recorded.
        $duration = $row['duration_ms'] ?? null;
        self::assertIsNumeric($duration);
        self::assertGreaterThanOrEqual(0, (int) $duration);
    }

    public function testARefusalIsAuditedUnderItsCodeAndCarriesNoSecret(): void
    {
        // The schema allows no member but key, so this is refused before the capability
        // runs; it is still audited, and the credential the caller sent is still the
        // thing that must not be written down.
        $response = $this->get(self::ROUTE . '?key=blogname&api_key=super-secret-value');
        self::assertSame(422, $response['status']);
        $requestId = self::requestId($response);

        $rows = Site::evaluate(self::readRows($requestId));
        $found = $rows['rows'] ?? null;
        self::assertIsArray($found);
        self::assertCount(1, $found);
        $row = $found[0];
        self::assertIsArray($row);

        self::assertSame('joos.validation_failed', $row['result']);
        // The query carried a credential; neither the row nor the answer may hold it.
        $context = $row['context'] ?? null;
        self::assertIsString($context);
        self::assertStringNotContainsString('super-secret-value', $context);
        self::assertStringNotContainsString('super-secret-value', (string) json_encode($response['body']));
    }

    public function testACapabilityStillAnswersWhenTheAuditRowCannotBeWritten(): void
    {
        // An audit write must never decide whether a request succeeds. The table is put
        // out of reach by a rename rather than dropped, so the site it belongs to is
        // left exactly as it was found whatever this test does.
        $hidden = Site::evaluate(self::hideTheAuditTable());

        self::assertTrue($hidden['hidden'] ?? false);

        try {
            $response = $this->get(self::ROUTE . '?key=blogname');

            self::assertSame(200, $response['status'], (string) json_encode($response['body']));
            self::assertSame(['key' => 'blogname', 'value' => $hidden['siteName'] ?? null], $response['body']['data']);
        } finally {
            $restored = Site::evaluate(self::restoreTheAuditTable());
            self::assertTrue($restored['restored'] ?? false);
        }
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

    private static function hideTheAuditTable(): string
    {
        return <<<'PHP'
        global $wpdb;
        $table = $wpdb->get_blog_prefix() . 'joos_audit';
        $wpdb->query('RENAME TABLE `' . $table . '` TO `' . $table . '_hidden`');
        joos_result([
            'hidden' => $wpdb->get_var("SHOW TABLES LIKE '" . $table . "'") === null,
            'siteName' => get_option('blogname'),
        ]);
        PHP;
    }

    private static function restoreTheAuditTable(): string
    {
        return <<<'PHP'
        global $wpdb;
        $table = $wpdb->get_blog_prefix() . 'joos_audit';
        $wpdb->query('RENAME TABLE `' . $table . '_hidden` TO `' . $table . '`');
        joos_result(['restored' => $wpdb->get_var("SHOW TABLES LIKE '" . $table . "'") === $table]);
        PHP;
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function get(string $path): array
    {
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", [
                'Accept: application/json, application/problem+json',
                'Authorization: Basic ' . base64_encode(
                    self::$administrator['login'] . ':' . self::$administrator['password'],
                ),
            ]),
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
