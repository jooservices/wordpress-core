<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-200 on a disposable WordPress: status.get@v1 answers the versions, the schema
 * state, the container state and the module counts, agrees with wp joos core doctor,
 * and is refused for a caller without manage_options.
 */
final class StatusGetTest extends TestCase
{
    private const ROUTE = '/wp-json/joos/v1/capabilities/status/get/v1';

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
                $login = 'joos200-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos200']);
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

    public function testAC1ItAnswersTheVersionsTheSchemaTheContainerAndTheModules(): void
    {
        $answer = $this->get(self::ROUTE, self::$administrator);

        self::assertSame(200, $answer['status'], (string) json_encode($answer['body']));
        $data = $answer['body']['data'] ?? null;
        self::assertIsArray($data);

        $core = $data['core'] ?? null;
        self::assertIsArray($core);
        $version = $core['version'] ?? null;
        self::assertIsString($version);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version);

        $php = $data['php'] ?? null;
        self::assertIsArray($php);
        $phpVersion = $php['version'] ?? null;
        self::assertIsString($phpVersion);
        self::assertSame(PHP_MAJOR_VERSION, (int) explode('.', $phpVersion)[0]);
        self::assertSame('8.3.0', $php['minimum'] ?? null);
        self::assertTrue($php['supported'] ?? null);

        $wordpress = $data['wordpress'] ?? null;
        self::assertIsArray($wordpress);
        self::assertIsString($wordpress['version'] ?? null);
        self::assertTrue($wordpress['supported'] ?? null);

        // The activation ran every migration, so nothing is outstanding on this site.
        $schema = $data['schema'] ?? null;
        self::assertIsArray($schema);
        self::assertTrue($schema['up_to_date'] ?? null);
        self::assertSame([], $schema['pending'] ?? null);

        $container = $data['container'] ?? null;
        self::assertIsArray($container);
        self::assertArrayHasKey('compiled', $container);
        self::assertIsBool($container['compiled']);

        $modules = $data['modules'] ?? null;
        self::assertIsArray($modules);
        self::assertIsInt($modules['total'] ?? null);
        self::assertIsArray($modules['states'] ?? null);
    }

    public function testAC2TheCapabilityAndTheDoctorCommandAgreeAboutTheSchema(): void
    {
        $answer = $this->get(self::ROUTE, self::$administrator);
        $doctor = Site::evaluate(<<<'PHP'
        require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';
        $report = \JOOservices\Core\Adapter\WordPress\Cli\SiteSchema::doctor()->execute();
        $lines = [];

        foreach ($report->lines() as $line) {
            $lines[] = [$line->level(), $line->text()];
        }

        joos_result(['hasPending' => $report->report()->hasPending(), 'lines' => $lines]);
        PHP);

        $data = $answer['body']['data'] ?? null;
        self::assertIsArray($data);
        $schema = $data['schema'] ?? null;
        self::assertIsArray($schema);

        // One reader, two surfaces: the command and the capability cannot disagree.
        self::assertSame($schema['up_to_date'] ?? null, !($doctor['hasPending'] ?? true));
        self::assertNotSame([], $doctor['lines'] ?? []);
    }

    public function testAC3AnOutstandingMigrationIsNamedAndThenDisappearsOnceItIsApplied(): void
    {
        // The schema version of one owner is rolled back, which is exactly what a site
        // that updated Core without running the migration looks like.
        $rolled = Site::evaluate(<<<'PHP'
        global $wpdb;
        $table = $wpdb->prefix . 'joos_schema_versions';
        $before = $wpdb->get_results("SELECT owner, migration FROM {$table} ORDER BY migration", ARRAY_A);
        $last = $wpdb->get_row("SELECT owner, migration FROM {$table} ORDER BY migration DESC LIMIT 1", ARRAY_A);
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE owner = %s AND migration = %s",
            $last['owner'],
            $last['migration']
        ));
        joos_result(['removed' => $last, 'before' => count($before)]);
        PHP);
        $removed = $rolled['removed'] ?? null;
        self::assertIsArray($removed);
        $migration = $removed['migration'] ?? null;
        $owner = $removed['owner'] ?? null;
        self::assertIsString($migration);
        self::assertIsString($owner);

        try {
            $answer = $this->get(self::ROUTE, self::$administrator);
            $data = $answer['body']['data'] ?? null;
            self::assertIsArray($data);
            $schema = $data['schema'] ?? null;
            self::assertIsArray($schema);

            self::assertFalse($schema['up_to_date'] ?? null, (string) json_encode($schema));
            self::assertStringContainsString($migration, (string) json_encode($schema['pending'] ?? []));
        } finally {
            Site::evaluate(
                'global $wpdb;' . "\n"
                . '$table = $wpdb->prefix . \'joos_schema_versions\';' . "\n"
                . '$wpdb->query($wpdb->prepare("INSERT INTO {$table} (owner, migration, applied_at)'
                . ' VALUES (%s, %s, UTC_TIMESTAMP())", '
                . var_export($owner, true) . ', '
                . var_export($migration, true) . '));' . "\n"
                . 'joos_result([\'restored\' => true]);' . "\n",
            );
        }

        $after = $this->get(self::ROUTE, self::$administrator);
        $data = $after['body']['data'] ?? null;
        self::assertIsArray($data);
        $schema = $data['schema'] ?? null;
        self::assertIsArray($schema);
        self::assertTrue($schema['up_to_date'] ?? null, (string) json_encode($schema));
    }

    public function testAC4ACallerWithoutManageOptionsIsRefused(): void
    {
        $refused = $this->get(self::ROUTE, self::$subscriber);

        self::assertSame(403, $refused['status'], (string) json_encode($refused['body']));
        self::assertSame('joos.forbidden', $refused['body']['code'] ?? null);
        self::assertArrayNotHasKey('data', $refused['body']);

        $anonymous = $this->get(self::ROUTE, null);

        self::assertSame(401, $anonymous['status'], (string) json_encode($anonymous['body']));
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
