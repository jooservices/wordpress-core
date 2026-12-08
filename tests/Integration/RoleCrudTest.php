<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-130 on a disposable WordPress: role.create@v1, role.get@v1, role.update@v1 and
 * role.delete@v1 over REST as an administrator, as a subscriber and anonymously. The roles
 * are read back through WordPress itself, so the test proves the site holds what the
 * capabilities say they stored, and that deleting a role moves its users with the WordPress
 * user functions.
 */
final class RoleCrudTest extends TestCase
{
    private const CREATE = '/wp-json/joos/v1/capabilities/role/create/v1';

    private const GET = '/wp-json/joos/v1/capabilities/role/get/v1';

    private const UPDATE = '/wp-json/joos/v1/capabilities/role/update/v1';

    private const DELETE = '/wp-json/joos/v1/capabilities/role/delete/v1';

    /** @var array{id: int, login: string, password: string} */
    private static array $administrator;

    /** @var array{id: int, login: string, password: string} */
    private static array $subscriber;

    private static string $baseUrl = '';

    private static string $run = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$baseUrl = 'http://127.0.0.1:' . self::port();

        self::$run = bin2hex(random_bytes(4));
        /** @var array{administrator: array{id: int, login: string, password: string}, subscriber: array{id: int, login: string, password: string}} $users */
        $users = Site::evaluate(
            '$run = ' . var_export(self::$run, true) . ";\n"
            . <<<'PHP'
            add_filter('wp_is_application_passwords_available', '__return_true');
            $active = get_option('active_plugins');
            $active = is_array($active) ? $active : [];
            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }
            $users = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos130-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos130']);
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

    public function testAnAdministratorCreatesReadsUpdatesAndDeletesARole(): void
    {
        $slug = 'joos130_crud_' . self::$run;

        $created = $this->call(self::CREATE, [
            'slug' => $slug,
            'name' => 'Crud role',
            'capabilities' => ['read' => true, 'edit_posts' => false],
        ]);
        self::assertSame(200, $created['status'], (string) json_encode($created['body']));
        self::assertSame(
            ['slug' => $slug, 'name' => 'Crud role', 'capabilities' => ['read' => true, 'edit_posts' => false]],
            $created['body']['data'] ?? null,
        );
        // WordPress itself holds the role, with the denial kept as a denial.
        self::assertSame(
            ['name' => 'Crud role', 'capabilities' => ['read' => true, 'edit_posts' => false]],
            $this->stored($slug),
        );

        $read = $this->call(self::GET . '?slug=' . $slug);
        self::assertSame($created['body']['data'], $read['body']['data'] ?? null);

        $updated = $this->call(self::UPDATE, [
            'slug' => $slug,
            'name' => 'Renamed',
            'capabilities' => ['read' => true, 'upload_files' => true],
        ]);
        self::assertSame(200, $updated['status'], (string) json_encode($updated['body']));
        self::assertSame(
            ['slug' => $slug, 'name' => 'Renamed', 'capabilities' => ['read' => true, 'upload_files' => true]],
            $updated['body']['data'] ?? null,
        );
        self::assertSame(
            ['name' => 'Renamed', 'capabilities' => ['read' => true, 'upload_files' => true]],
            $this->stored($slug),
        );

        $deleted = $this->call(self::DELETE, ['slug' => $slug]);
        self::assertSame(200, $deleted['status'], (string) json_encode($deleted['body']));
        self::assertSame(
            ['slug' => $slug, 'deleted' => true, 'reassigned' => 0, 'reassigned_to' => null],
            $deleted['body']['data'] ?? null,
        );
        self::assertNull($this->stored($slug));
    }

    public function testARoleWithoutCapabilitiesRoundTripsAsAnEmptyObject(): void
    {
        $slug = 'joos130_bare_' . self::$run;

        $created = $this->call(self::CREATE, ['slug' => $slug, 'name' => 'Bare']);

        self::assertSame(200, $created['status'], (string) json_encode($created['body']));
        $data = $created['body']['data'] ?? null;
        self::assertIsArray($data);
        self::assertSame([], $data['capabilities'] ?? null);

        $this->call(self::DELETE, ['slug' => $slug]);
    }

    public function testCreatingARoleThatExistsIsAConflictAndChangesNothing(): void
    {
        $slug = 'joos130_dup_' . self::$run;
        $this->call(self::CREATE, ['slug' => $slug, 'name' => 'First', 'capabilities' => ['read' => true]]);

        $again = $this->call(self::CREATE, [
            'slug' => $slug,
            'name' => 'Second',
            'capabilities' => ['manage_options' => true],
        ]);

        self::assertSame(409, $again['status']);
        self::assertSame('joos.conflict', $again['body']['code'] ?? null);
        self::assertSame(
            ['name' => 'First', 'capabilities' => ['read' => true]],
            $this->stored($slug),
        );

        $this->call(self::DELETE, ['slug' => $slug]);
    }

    public function testReadingUpdatingOrDeletingARoleThatDoesNotExistIsNotFound(): void
    {
        $slug = 'joos130_ghost_' . self::$run;

        foreach (
            [
            $this->call(self::GET . '?slug=' . $slug),
            $this->call(self::UPDATE, ['slug' => $slug, 'name' => 'Ghost']),
            $this->call(self::DELETE, ['slug' => $slug]),
            ] as $answer
        ) {
            self::assertSame(404, $answer['status']);
            self::assertSame('joos.not_found', $answer['body']['code'] ?? null);
        }
    }

    public function testDeletingARoleUsersStillHoldIsRefusedUnlessTheyAreReassignedAndTheReportSaysHowMany(): void
    {
        $slug = 'joos130_held_' . self::$run;
        $this->call(self::CREATE, ['slug' => $slug, 'name' => 'Held', 'capabilities' => ['read' => true]]);
        $holders = Site::evaluate(
            '$slug = ' . var_export($slug, true) . ';$run = ' . var_export(self::$run, true) . ";\n"
            . <<<'PHP'
            $ids = [];
            foreach (['a', 'b'] as $suffix) {
                $login = 'joos130-holder-' . $suffix . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $slug,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $ids[] = $id;
            }
            joos_result(['ids' => $ids]);
            PHP,
        )['ids'] ?? [];

        $refused = $this->call(self::DELETE, ['slug' => $slug]);
        self::assertSame(409, $refused['status']);
        self::assertSame('joos.conflict', $refused['body']['code'] ?? null);
        self::assertNotNull($this->stored($slug), 'The refused delete removed the role.');

        $missing = $this->call(self::DELETE, ['slug' => $slug, 'reassign_to' => 'joos130_ghost_' . self::$run]);
        self::assertSame(422, $missing['status']);
        self::assertSame('joos.validation_failed', $missing['body']['code'] ?? null);
        $still = Site::evaluate($this->holdersOf($slug))['ids'] ?? null;
        self::assertSame($holders, $still, 'A refused delete moved users.');

        $moved = $this->call(self::DELETE, ['slug' => $slug, 'reassign_to' => 'subscriber']);
        self::assertSame(200, $moved['status'], (string) json_encode($moved['body']));
        self::assertSame(
            ['slug' => $slug, 'deleted' => true, 'reassigned' => 2, 'reassigned_to' => 'subscriber'],
            $moved['body']['data'] ?? null,
        );
        self::assertNull($this->stored($slug));
        $roles = Site::evaluate(
            '$ids = ' . var_export($holders, true) . ";\n"
            . "joos_result(['roles' => array_map(static fn (\$id) => get_userdata(\$id)->roles, \$ids)]);",
        )['roles'] ?? null;
        self::assertSame([['subscriber'], ['subscriber']], $roles);
    }

    public function testASubscriberIsRefusedEveryOperationAndGetsNoData(): void
    {
        $slug = 'joos130_secret_' . self::$run;
        $this->call(self::CREATE, ['slug' => $slug, 'name' => 'Secret', 'capabilities' => ['read' => true]]);

        foreach (
            [
            $this->call(self::GET . '?slug=' . $slug, null, self::$subscriber),
            $this->call(self::CREATE, ['slug' => $slug . '_x', 'name' => 'X'], self::$subscriber),
            $this->call(self::UPDATE, ['slug' => $slug, 'name' => 'Hijacked'], self::$subscriber),
            $this->call(self::DELETE, ['slug' => $slug], self::$subscriber),
            ] as $answer
        ) {
            self::assertSame(403, $answer['status']);
            self::assertSame('joos.forbidden', $answer['body']['code'] ?? null);
            self::assertArrayNotHasKey('data', $answer['body']);
            self::assertStringNotContainsString('Secret', (string) json_encode($answer['body']));
        }

        self::assertSame(
            ['name' => 'Secret', 'capabilities' => ['read' => true]],
            $this->stored($slug),
        );
        self::assertNull($this->stored($slug . '_x'));

        $anonymous = $this->request('GET', self::GET . '?slug=' . $slug, null, null);
        self::assertSame(401, $anonymous['status']);

        $this->call(self::DELETE, ['slug' => $slug]);
    }

    /**
     * One call as the administrator, or as the caller given: a body means POST.
     *
     * @param array<string, mixed>|null $body
     * @param array{id: int, login: string, password: string}|null $as
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function call(string $path, ?array $body = null, ?array $as = null): array
    {
        return $this->request($body === null ? 'GET' : 'POST', $path, $as ?? self::$administrator, $body);
    }

    /**
     * The role as WordPress itself holds it, or null when the site has no such role.
     *
     * @return array{name: string, capabilities: array<string, bool>}|null
     */
    private function stored(string $slug): ?array
    {
        $answer = Site::evaluate(
            '$role = get_role(' . var_export($slug, true) . ");\n"
            . "joos_result(['role' => \$role === null ? null : [\n"
            . "'name' => wp_roles()->get_names()[\$role->name],\n"
            . "'capabilities' => \$role->capabilities,\n"
            . ']]);',
        );
        $role = $answer['role'] ?? null;

        /** @var array{name: string, capabilities: array<string, bool>}|null $role */
        return is_array($role) ? $role : null;
    }

    private function holdersOf(string $slug): string
    {
        return "\$ids = get_users(['role' => " . var_export($slug, true) . ", 'fields' => 'ID', 'orderby' => 'ID']);\n"
            . "joos_result(['ids' => array_map('intval', \$ids)]);";
    }

    /**
     * One HTTP call to the disposable site, with the caller's application password when
     * there is a caller.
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
