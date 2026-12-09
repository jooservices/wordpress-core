<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-196 on a disposable WordPress: module.list@v1 answers what the module
 * lifecycle recorded, pages by cursor, and is refused for a caller who may not read
 * the installation.
 *
 * The rows are written through the repository on the site itself, because the point of
 * this test is the read over HTTP: the lifecycle's own writes are covered elsewhere.
 */
final class ModuleListTest extends TestCase
{
    private const ROUTE = '/wp-json/joos/v1/capabilities/module/list/v1';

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
        /** @var array<string, array{id: int, login: string, password: string}> $users */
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
            require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            $users = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos196-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos196']);
                $users[$role] = ['id' => $id, 'login' => $login, 'password' => $password[0]];
            }
            joos_result($users);
            PHP,
        );
        self::$administrator = $users['administrator'];
        self::$subscriber = $users['subscriber'];
        Site::evaluate(self::writeRows());
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAC1AndAC2EveryModuleIsAnsweredAndAFailedOneCarriesItsReason(): void
    {
        $answer = $this->get(self::ROUTE . '?pageSize=100', self::$administrator);

        self::assertSame(200, $answer['status'], (string) json_encode($answer['body']));
        $data = $answer['body']['data'] ?? null;
        self::assertIsArray($data);
        $items = $data['items'] ?? null;
        self::assertIsArray($items);
        $byModule = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            $module = $item['module'] ?? null;
            self::assertIsString($module);
            $byModule[$module] = $item;
        }

        $orders = $byModule['joos196-orders'] ?? null;
        self::assertIsArray($orders);
        self::assertSame('active', $orders['state'] ?? null);
        self::assertSame('1.2.0', $orders['version'] ?? null);
        // A module with nothing to say answers a message of null, and the member is
        // there to be read: ?? would hide the difference between null and absent.
        self::assertArrayHasKey('message', $orders);
        self::assertNull($orders['message']);
        self::assertSame('failed', $byModule['joos196-billing']['state'] ?? null);
        self::assertSame(
            'Its manifest names a Core range this site is outside of.',
            $byModule['joos196-billing']['message'] ?? null,
        );
        self::assertIsString($byModule['joos196-billing']['updated_at'] ?? null);
    }

    public function testAC4ItWalksEveryPageWithTheCursorThePageBeforeAnswered(): void
    {
        // The bound comes from what this site holds rather than from a number written
        // here: tools/with-disposable-site reuses a site that is already up, and its
        // module table keeps whatever earlier runs recorded.
        $all = $this->get(self::ROUTE . '?pageSize=100', self::$administrator);
        self::assertSame(200, $all['status'], (string) json_encode($all['body']));
        $data = $all['body']['data'] ?? null;
        self::assertIsArray($data);
        $items = $data['items'] ?? null;
        self::assertIsArray($items);
        self::assertArrayHasKey('next', $data);
        self::assertNull($data['next'], 'This site holds more than one page of 100 modules.');
        // Held before the walk, because the loop below reassigns $items page by page.
        $total = count($items);
        $cap = $total + 2;

        $seen = [];
        $cursor = null;
        $pages = 0;

        do {
            $query = 'pageSize=1';

            if (is_string($cursor)) {
                $query .= '&cursor=' . rawurlencode($cursor);
            }

            $answer = $this->get(self::ROUTE . '?' . $query, self::$administrator);
            self::assertSame(200, $answer['status'], (string) json_encode($answer['body']));
            $data = $answer['body']['data'] ?? null;
            self::assertIsArray($data);
            $items = $data['items'] ?? null;
            self::assertIsArray($items);
            self::assertLessThanOrEqual(1, count($items));

            foreach ($items as $item) {
                self::assertIsArray($item);
                $module = $item['module'] ?? null;
                self::assertIsString($module);
                $seen[] = $module;
            }

            $cursor = $data['next'] ?? null;
            self::assertTrue($cursor === null || is_string($cursor));
            ++$pages;
        } while (is_string($cursor) && $pages < $cap);

        // Every module exactly once, and the walk ended because the cursor ran out
        // rather than because the safety bound stopped it.
        self::assertNull($cursor);
        self::assertSame($total, count($seen));
        self::assertSame(count($seen), count(array_unique($seen)));
        self::assertContains('joos196-orders', $seen);
        self::assertContains('joos196-billing', $seen);
    }

    public function testAC3ACallerWhoMayNotReadTheInstallationIsRefused(): void
    {
        $refused = $this->get(self::ROUTE, self::$subscriber);

        self::assertSame(403, $refused['status'], (string) json_encode($refused['body']));
        self::assertSame('joos.forbidden', $refused['body']['code'] ?? null);
        self::assertArrayNotHasKey('data', $refused['body']);

        $anonymous = $this->get(self::ROUTE, null);

        self::assertSame(401, $anonymous['status'], (string) json_encode($anonymous['body']));

        // The route and the wp joos core command of every exposed contract are
        // asserted generically by the kernel test and by RestExposureTest, so what
        // this test adds is the refusal of a caller who holds no activate_plugins.
    }

    /**
     * Two rows written through the repository the lifecycle itself writes with: one
     * active module and one that failed with a reason.
     */
    private static function writeRows(): string
    {
        return <<<'PHP'
        require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';
        global $wpdb;
        $database = new \JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase($wpdb);
        $cache = new \JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort();
        $modules = new \JOOservices\Core\Persistence\Repository\ModuleStateRepository($database, $cache);
        $modules->save('joos196-orders', 'active', '1.2.0');
        $modules->save(
            'joos196-billing',
            'failed',
            '0.9.0',
            'Its manifest names a Core range this site is outside of.'
        );
        joos_result(['written' => true]);
        PHP;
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
