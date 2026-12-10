<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-201 on a disposable WordPress: the page that carries the admin application.
 *
 * Every request is made the way a browser makes one: a real login, the session cookie it
 * sets, and the pages of wp-admin read as HTML. What an administrator sees and what an
 * editor does not is therefore what WordPress itself decided, not what a unit saw.
 * The bundle must have been built (make assets), because the page loads it.
 */
final class AdminApplicationTest extends TestCase
{
    private const PAGE = '/wp-admin/admin.php?page=joos-core';

    /** @var array{login: string, password: string} */
    private static array $administrator;

    /** @var array{login: string, password: string} */
    private static array $editor;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$baseUrl = 'http://127.0.0.1:' . self::port();

        $run = bin2hex(random_bytes(4));
        /** @var array{administrator: array{login: string, password: string}, editor: array{login: string, password: string}} $users */
        $users = Site::evaluate(
            '$run = ' . var_export($run, true) . ";\n"
            . <<<'PHP'
            $active = get_option('active_plugins');
            $active = is_array($active) ? $active : [];
            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            $users = [];
            foreach (['administrator', 'editor'] as $role) {
                $login = 'joos201-' . $role . '-' . $run;
                $password = wp_generate_password(24, false);
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => $password,
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $users[$role] = ['login' => $login, 'password' => $password];
            }
            joos_result($users);
            PHP,
        );
        self::$administrator = $users['administrator'];
        self::$editor = $users['editor'];
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAC1AnAdministratorSeesTheMenuAndThePageLoadsTheBundleAfterWordPressPackages(): void
    {
        $session = $this->login(self::$administrator);

        $dashboard = $this->get('/wp-admin/index.php', $session);
        self::assertSame(200, $dashboard['status']);
        self::assertStringContainsString(
            'page=joos-core',
            $dashboard['body'],
            'The menu entry is not on the dashboard.',
        );
        self::assertStringContainsString('JOOS Core', $dashboard['body']);

        $page = $this->get(self::PAGE, $session);
        self::assertSame(200, $page['status'], substr($page['body'], 0, 500));
        self::assertStringContainsString('<div id="joos-core-admin"></div>', $page['body']);
        self::assertStringContainsString('build/assets/index.js', $page['body']);
        // The packages the bundle was built against are on the page, and before the bundle.
        $bundle = $this->positionOfScript($page['body'], 'joos-core-admin');

        foreach (['wp-components', 'wp-data', 'wp-element', 'wp-i18n'] as $handle) {
            self::assertLessThan(
                $bundle,
                $this->positionOfScript($page['body'], $handle),
                $handle . ' comes after the bundle.',
            );
        }

        // The configuration the bundle reads as it starts, before the bundle.
        $config = $this->configOf($page['body']);
        self::assertStringContainsString('/wp-json/', $config['restUrl']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{10}$/', $config['nonce']);
        self::assertLessThan($bundle, (int) strpos($page['body'], 'window.joosCoreAdmin'));
        // No data in the markup: the page is a shell.
        self::assertStringNotContainsString('failed to boot', $page['body']);
    }

    public function testAC1TheBundleTheBrowserIsToldToLoadIsAFileTheSiteServes(): void
    {
        $session = $this->login(self::$administrator);
        $page = $this->get(self::PAGE, $session);
        $found = preg_match('#src=["\']([^"\']*build/assets/index\.js[^"\']*)["\']#', $page['body'], $match);
        self::assertSame(1, $found);

        $bundle = $this->get((string) parse_url(html_entity_decode($match[1]), PHP_URL_PATH), $session);

        self::assertSame(200, $bundle['status']);
        self::assertGreaterThan(1000, strlen($bundle['body']));
        // The source of a WordPress package is not in it: WordPress already served that.
        self::assertStringNotContainsString('@wordpress/components', $bundle['body']);
    }

    public function testAC2AnEditorSeesNoMenuAndIsRefusedThePageRatherThanShownAnEmptyApplication(): void
    {
        $session = $this->login(self::$editor);

        $dashboard = $this->get('/wp-admin/index.php', $session);
        self::assertSame(200, $dashboard['status']);
        self::assertStringNotContainsString('page=joos-core', $dashboard['body']);

        $page = $this->get(self::PAGE, $session);
        self::assertSame(403, $page['status']);
        self::assertStringContainsString('not allowed to access this page', $page['body']);
        self::assertStringNotContainsString('joos-core-admin', $page['body']);
    }

    public function testAC4TheSessionAndItsNonceAreWhatTheApplicationReachesCoreWith(): void
    {
        $session = $this->login(self::$administrator);
        $page = $this->get(self::PAGE, $session);
        $config = $this->configOf($page['body']);
        $route = '/wp-json/joos/v1/capabilities/status/get/v1';

        $withNonce = $this->get($route, $session, ['X-WP-Nonce: ' . $config['nonce']]);
        self::assertSame(200, $withNonce['status'], $withNonce['body']);
        $data = $this->members($this->members($withNonce['body'])['data'] ?? null);
        self::assertIsArray($data['core'] ?? null);

        // The cookie alone is not proof of who is asking: WordPress asks for the nonce too,
        // and a request without it is a caller that proved nothing.
        $withoutNonce = $this->get($route, $session);
        self::assertSame(401, $withoutNonce['status'], $withoutNonce['body']);
        self::assertSame('joos.unauthenticated', $this->members($withoutNonce['body'])['code'] ?? null);
    }

    /**
     * Where in the page the script of a handle is written. WordPress names a script tag
     * after its handle and writes the attribute with whichever quote its version prefers.
     */
    private function positionOfScript(string $html, string $handle): int
    {
        $pattern = '/<script[^>]*id=["\']' . preg_quote($handle, '/') . '-js["\']/';
        $found = preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE);
        self::assertSame(1, $found, $handle . ' is not on the page.');
        $position = $match[0][1] ?? null;
        self::assertIsInt($position);

        return $position;
    }

    /**
     * What the page told the bundle: where the REST API is and the nonce of the session.
     *
     * @return array{restUrl: string, nonce: string}
     */
    private function configOf(string $html): array
    {
        self::assertSame(1, preg_match('/window\.joosCoreAdmin = (\{.*?\});/s', $html, $match));
        $config = $this->members($match[1] ?? '');
        self::assertSame(['nonce', 'restUrl'], $this->sorted(array_keys($config)));
        $restUrl = $config['restUrl'] ?? null;
        $nonce = $config['nonce'] ?? null;
        self::assertIsString($restUrl);
        self::assertIsString($nonce);

        return ['restUrl' => $restUrl, 'nonce' => $nonce];
    }

    /**
     * The members of a JSON object, or of nothing when the value is not one.
     *
     * @return array<string, mixed>
     */
    private function members(mixed $json): array
    {
        $decoded = is_string($json) ? json_decode($json, true) : $json;
        $members = [];

        foreach (is_array($decoded) ? $decoded : [] as $name => $value) {
            $members[(string) $name] = $value;
        }

        return $members;
    }

    /**
     * A real login, the way a browser does it: the form is posted with the test cookie
     * WordPress looks for, and the cookies it answers with are what the next request sends.
     *
     * @param array{login: string, password: string} $user
     */
    private function login(array $user): string
    {
        $answer = $this->send('POST', '/wp-login.php', [
            'Cookie: wordpress_test_cookie=WP%20Cookie%20check',
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query(['log' => $user['login'], 'pwd' => $user['password'], 'wp-submit' => 'Log In']));

        $cookies = [];

        foreach ($answer['headers'] as $header) {
            if (preg_match('/^Set-Cookie:\s*([^=]+=[^;]*)/i', $header, $pair) === 1) {
                $cookies[] = $pair[1];
            }
        }

        self::assertNotSame([], $cookies, 'The login set no cookie: ' . substr($answer['body'], 0, 300));

        return implode('; ', $cookies);
    }

    /**
     * @param list<string> $extra
     * @return array{status: int, headers: list<string>, body: string}
     */
    private function get(string $path, string $session, array $extra = []): array
    {
        return $this->send('GET', $path, ['Cookie: ' . $session, ...$extra], null);
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, headers: list<string>, body: string}
     */
    private function send(string $method, string $path, array $headers, ?string $body): array
    {
        $options = [
            'method' => $method,
            'header' => implode("\r\n", [...$headers, 'Accept: text/html,application/json']),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 60,
        ];

        if ($body !== null) {
            $options['content'] = $body;
        }

        $stream = fopen(self::$baseUrl . $path, 'r', false, stream_context_create(['http' => $options]));

        if ($stream === false) {
            throw new RuntimeException('The disposable site did not answer ' . $path . '.');
        }

        $raw = (string) stream_get_contents($stream);
        $wrapper = stream_get_meta_data($stream)['wrapper_data'] ?? [];
        fclose($stream);
        $status = 0;
        $lines = [];

        foreach (is_array($wrapper) ? $wrapper : [] as $line) {
            if (!is_string($line)) {
                continue;
            }

            $lines[] = $line;

            if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        return ['status' => $status, 'headers' => $lines, 'body' => $raw];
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
