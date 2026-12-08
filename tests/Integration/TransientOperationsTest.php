<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-126 on a disposable WordPress: transient.get@v1, transient.set@v1 and
 * transient.delete@v1 read, write and remove an allowlisted transient, the write
 * carries the lifetime the caller asked for, a lifetime that has passed reads as
 * absent rather than as an error, and a key outside the allowlist is refused with the
 * same code a settings key outside its allowlist gets. The run also reports whether an
 * external object cache was in use, because get_transient and its siblings behave the
 * same either way and the report must say which one was measured.
 */
final class TransientOperationsTest extends TestCase
{
    private const GET_ROUTE = '/wp-json/joos/v1/capabilities/transient/get/v1';

    private const SET_ROUTE = '/wp-json/joos/v1/capabilities/transient/set/v1';

    private const DELETE_ROUTE = '/wp-json/joos/v1/capabilities/transient/delete/v1';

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
            $login = 'joos126-admin-' . $run;
            $id = wp_insert_user([
                'user_login' => $login,
                'user_pass' => wp_generate_password(24),
                'user_email' => $login . '@example.test',
                'role' => 'administrator',
            ]);
            if (is_wp_error($id)) {
                throw new RuntimeException($id->get_error_message());
            }
            $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos126']);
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

    public function testAnAdministratorSetsAndReadsBackAnAllowlistedTransientWithItsLifetime(): void
    {
        $written = $this->post(self::SET_ROUTE, ['key' => 'update_core', 'value' => '6.0', 'expiration' => 0]);

        self::assertSame(200, $written['status'], (string) json_encode($written['body']));
        self::assertSame(
            ['key' => 'update_core', 'value' => '6.0', 'expiration' => 0],
            $written['body']['data'] ?? null,
        );

        $read = $this->get(self::GET_ROUTE . '?key=update_core', self::$administrator);

        self::assertSame(200, $read['status'], (string) json_encode($read['body']));
        self::assertSame(['key' => 'update_core', 'value' => '6.0'], $read['body']['data'] ?? null);
    }

    public function testATransientWithAOneSecondLifetimeReadsAsAbsentAfterItPasses(): void
    {
        $written = $this->post(self::SET_ROUTE, ['key' => 'update_plugins', 'value' => 'fleeting', 'expiration' => 1]);

        self::assertSame(200, $written['status'], (string) json_encode($written['body']));

        // The value really was there while its lifetime lasted.
        $stored = Site::evaluate("joos_result(['value' => get_transient('update_plugins')]);");
        self::assertSame('fleeting', $stored['value'] ?? null);

        // Let the lifetime pass, then read through the capability: the answer is the
        // value false, the same absence a never-set transient answers, not an error.
        sleep(2);
        $read = $this->get(self::GET_ROUTE . '?key=update_plugins', self::$administrator);

        self::assertSame(200, $read['status'], (string) json_encode($read['body']));
        self::assertSame(['key' => 'update_plugins', 'value' => false], $read['body']['data'] ?? null);
    }

    public function testAnAllowlistedTransientIsRemovedAndThenReadsAsAbsent(): void
    {
        $this->post(self::SET_ROUTE, ['key' => 'update_themes', 'value' => '2026', 'expiration' => 0]);

        $removed = $this->post(self::DELETE_ROUTE, ['key' => 'update_themes']);

        self::assertSame(200, $removed['status'], (string) json_encode($removed['body']));
        self::assertSame(['key' => 'update_themes'], $removed['body']['data'] ?? null);

        $read = $this->get(self::GET_ROUTE . '?key=update_themes', self::$administrator);

        self::assertSame(200, $read['status'], (string) json_encode($read['body']));
        self::assertSame(['key' => 'update_themes', 'value' => false], $read['body']['data'] ?? null);
    }

    public function testAKeyOutsideTheAllowlistIsRefusedWithTheSettingsCodeForEveryOperation(): void
    {
        Site::evaluate("set_transient('some_plugin_cache', 'secret', 0); joos_result([]);");

        $read = $this->get(self::GET_ROUTE . '?key=some_plugin_cache', self::$administrator);
        $written = $this->post(self::SET_ROUTE, ['key' => 'some_plugin_cache', 'value' => 'x', 'expiration' => 0]);
        $removed = $this->post(self::DELETE_ROUTE, ['key' => 'some_plugin_cache']);

        foreach ([$read, $written, $removed] as $response) {
            self::assertSame(403, $response['status'], (string) json_encode($response['body']));
            self::assertSame('joos.setting.not_exposed', $response['body']['code'] ?? null);
            self::assertStringNotContainsString('secret', (string) json_encode($response['body']));
        }

        // The refused delete really did not happen.
        $stored = Site::evaluate("joos_result(['value' => get_transient('some_plugin_cache')]);");
        self::assertSame('secret', $stored['value'] ?? null);
    }

    public function testTheOperationsWorkAndReportWhetherAnExternalObjectCacheIsInUse(): void
    {
        // get_transient, set_transient and delete_transient route through WordPress's
        // own cache switch, so this works the same with and without an external object
        // cache; the report records which one the site actually used.
        // wp_using_ext_object_cache() reports which cache backend get_transient and its
        // siblings route through, so the report names the one that was actually measured.
        $state = Site::evaluate(
            "joos_result(['external_object_cache' => wp_using_ext_object_cache() ? 'external' : 'builtin']);",
        );
        self::assertSame('builtin', $state['external_object_cache'] ?? null);

        $written = $this->post(self::SET_ROUTE, ['key' => 'update_core', 'value' => 'round-trip', 'expiration' => 60]);
        $read = $this->get(self::GET_ROUTE . '?key=update_core', self::$administrator);

        self::assertSame(200, $written['status'], (string) json_encode($written['body']));
        self::assertSame(['key' => 'update_core', 'value' => 'round-trip'], $read['body']['data'] ?? null);
    }

    public function testTheOperationsRouteThroughTheCacheWhenTheSiteUsesAnExternalOne(): void
    {
        // The half of AC3 the disposable site cannot show over HTTP: with an external
        // object cache, set_transient stores no _transient_* option at all and
        // get_transient reads the cache. The flag is turned on inside one request, so
        // the ports take the external path for real, and the absence of the options is
        // what proves which path ran. The limit is honest: this is one process, not a
        // cache that survives between requests.
        $answer = Site::evaluate(<<<'PHP'
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
            // A key of its own, cleared first, so an option another test left behind
            // cannot be mistaken for one this write created.
            delete_transient('update_themes');
            wp_using_ext_object_cache(true);
            $reader = new \JOOservices\Core\Adapter\WordPress\Transients\WordPressTransientReader();
            $writer = new \JOOservices\Core\Adapter\WordPress\Transients\WordPressTransientWriter();
            global $wpdb;
            $written = $writer->write('update_themes', 'through-the-cache', 60);
            $read = $reader->read('update_themes');
            $options = (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '_transient%update_themes'"
            );
            $deleted = $writer->delete('update_themes');
            joos_result([
                'external' => wp_using_ext_object_cache(),
                'written' => $written,
                'read' => $read,
                'options' => $options,
                'deleted' => $deleted,
                'after' => $reader->read('update_themes'),
            ]);
            PHP);

        self::assertTrue($answer['external'] ?? null);
        self::assertTrue($answer['written'] ?? null);
        self::assertSame('through-the-cache', $answer['read'] ?? null);
        // Nothing in the options table: the value went to the cache, which is the path
        // this test exists to exercise.
        self::assertSame(0, $answer['options'] ?? null);
        self::assertTrue($answer['deleted'] ?? null);
        self::assertFalse($answer['after'] ?? null);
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
     * @param array<string, mixed> $body
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function post(string $path, array $body): array
    {
        return $this->request('POST', $path, self::$administrator, $body);
    }

    /**
     * One HTTP call to the disposable site, with the caller's application password.
     *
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
