<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-131 on a disposable WordPress: capability.grant@v1 and capability.revoke@v1 over
 * REST, on a role and on a single user, read back through WordPress itself.
 *
 * The escalation rule is the point of the ticket, so it is proved against a real site: an
 * administrator holds promote_users and so passes the capability's own policy, and is
 * still refused a capability nobody on the site holds. Every one of the four calls is
 * followed into joos_audit, because an operation this dangerous is only acceptable if it
 * leaves a trail naming who did it, to what, and with which capability.
 */
final class CapabilityGrantAndRevokeTest extends TestCase
{
    private const GRANT = '/wp-json/joos/v1/capabilities/capability/grant/v1';

    private const REVOKE = '/wp-json/joos/v1/capabilities/capability/revoke/v1';

    private const ROLE_CREATE = '/wp-json/joos/v1/capabilities/role/create/v1';

    private const ROLE_DELETE = '/wp-json/joos/v1/capabilities/role/delete/v1';

    /** A capability no WordPress role defines, so no caller can hold it. */
    private const UNHELD = 'joos131_nobody_holds_this';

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
            require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            $users = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos131-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos131']);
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

    public function testACapabilityIsGrantedToARoleAndTakenBackAndEveryCallIsAudited(): void
    {
        $slug = $this->role('grant');

        $granted = $this->call(self::GRANT, ['capability' => 'upload_files', 'role' => $slug]);
        self::assertSame(200, $granted['status'], (string) json_encode($granted['body']));
        self::assertSame(
            ['target' => 'role', 'role' => $slug, 'capability' => 'upload_files', 'changed' => true],
            $granted['body']['data'] ?? null,
        );
        // WordPress itself now gives the capability to everyone holding the role.
        self::assertTrue($this->roleHolds($slug, 'upload_files'));
        $this->assertAudited($granted, 'capability.grant@v1', 'ok', [$slug, 'upload_files']);

        $revoked = $this->call(self::REVOKE, ['capability' => 'upload_files', 'role' => $slug]);
        self::assertSame(200, $revoked['status'], (string) json_encode($revoked['body']));
        self::assertSame(
            ['target' => 'role', 'role' => $slug, 'capability' => 'upload_files', 'changed' => true],
            $revoked['body']['data'] ?? null,
        );
        self::assertFalse($this->roleHolds($slug, 'upload_files'));
        $this->assertAudited($revoked, 'capability.revoke@v1', 'ok', [$slug, 'upload_files']);

        $this->call(self::ROLE_DELETE, ['slug' => $slug]);
    }

    public function testACapabilityIsGrantedToOneUserAndTakenBackAndEveryCallIsAudited(): void
    {
        $id = self::$subscriber['id'];

        $granted = $this->call(self::GRANT, ['capability' => 'upload_files', 'user' => $id]);
        self::assertSame(200, $granted['status'], (string) json_encode($granted['body']));
        self::assertSame(
            ['target' => 'user', 'user' => $id, 'capability' => 'upload_files', 'changed' => true],
            $granted['body']['data'] ?? null,
        );
        // It is the user's own capability now, and their role is untouched.
        self::assertSame(
            ['own' => true, 'effective' => true, 'roles' => ['subscriber']],
            $this->userHolds($id, 'upload_files'),
        );
        $this->assertAudited($granted, 'capability.grant@v1', 'ok', [(string) $id, 'upload_files']);

        $revoked = $this->call(self::REVOKE, ['capability' => 'upload_files', 'user' => $id]);
        self::assertSame(200, $revoked['status'], (string) json_encode($revoked['body']));
        self::assertSame(
            ['target' => 'user', 'user' => $id, 'capability' => 'upload_files', 'changed' => true],
            $revoked['body']['data'] ?? null,
        );
        self::assertSame(
            ['own' => false, 'effective' => false, 'roles' => ['subscriber']],
            $this->userHolds($id, 'upload_files'),
        );
        $this->assertAudited($revoked, 'capability.revoke@v1', 'ok', [(string) $id, 'upload_files']);
    }

    public function testAnAdministratorCannotGrantACapabilityNobodyHolds(): void
    {
        $slug = $this->role('escalation');

        $refused = $this->call(self::GRANT, ['capability' => self::UNHELD, 'role' => $slug]);

        self::assertSame(403, $refused['status'], (string) json_encode($refused['body']));
        self::assertSame('joos.capability.not_held', $refused['body']['code'] ?? null);
        // The site is exactly as it was: the refusal came before the write.
        self::assertFalse($this->roleHolds($slug, self::UNHELD));
        $this->assertAudited($refused, 'capability.grant@v1', 'joos.capability.not_held', [self::UNHELD]);

        $this->call(self::ROLE_DELETE, ['slug' => $slug]);
    }

    public function testACapabilityTheCallerDoesHoldIsGrantedOn(): void
    {
        $slug = $this->role('held');

        // promote_users is what the administrator needed to reach this capability at all,
        // so handing it on is allowed where an unheld capability is not.
        $granted = $this->call(self::GRANT, ['capability' => 'promote_users', 'role' => $slug]);

        self::assertSame(200, $granted['status'], (string) json_encode($granted['body']));
        self::assertTrue($this->roleHolds($slug, 'promote_users'));

        $this->call(self::REVOKE, ['capability' => 'promote_users', 'role' => $slug]);
        $this->call(self::ROLE_DELETE, ['slug' => $slug]);
    }

    public function testGrantingWhatIsHeldAndRevokingWhatIsNotAreReportedAsNoChange(): void
    {
        $slug = $this->role('idempotent');
        $this->call(self::GRANT, ['capability' => 'upload_files', 'role' => $slug]);

        $again = $this->call(self::GRANT, ['capability' => 'upload_files', 'role' => $slug]);
        self::assertSame(200, $again['status'], (string) json_encode($again['body']));
        self::assertSame(
            ['target' => 'role', 'role' => $slug, 'capability' => 'upload_files', 'changed' => false],
            $again['body']['data'] ?? null,
        );
        self::assertTrue($this->roleHolds($slug, 'upload_files'));

        $absent = $this->call(self::REVOKE, ['capability' => 'edit_theme_options', 'role' => $slug]);
        self::assertSame(200, $absent['status'], (string) json_encode($absent['body']));
        self::assertSame(
            ['target' => 'role', 'role' => $slug, 'capability' => 'edit_theme_options', 'changed' => false],
            $absent['body']['data'] ?? null,
        );

        $this->call(self::REVOKE, ['capability' => 'upload_files', 'role' => $slug]);
        $this->call(self::ROLE_DELETE, ['slug' => $slug]);
    }

    public function testASubscriberIsRefusedByThePolicyBeforeTheHandlerIsReached(): void
    {
        $slug = $this->role('subscriber');

        $refused = $this->call(
            self::GRANT,
            ['capability' => 'read', 'role' => $slug],
            self::$subscriber,
        );

        self::assertSame(403, $refused['status'], (string) json_encode($refused['body']));
        self::assertSame('joos.forbidden', $refused['body']['code'] ?? null);

        $this->call(self::ROLE_DELETE, ['slug' => $slug]);
    }

    public function testARoleOrUserTheSiteDoesNotHaveIsNotFoundAndNamingNeitherIsRefused(): void
    {
        $ghost = $this->call(self::GRANT, ['capability' => 'upload_files', 'role' => 'joos131_ghost']);
        self::assertSame(404, $ghost['status']);
        self::assertSame('joos.not_found', $ghost['body']['code'] ?? null);

        $noSuchUser = $this->call(self::REVOKE, ['capability' => 'upload_files', 'user' => 999999]);
        self::assertSame(404, $noSuchUser['status']);
        self::assertSame('joos.not_found', $noSuchUser['body']['code'] ?? null);

        $neither = $this->call(self::GRANT, ['capability' => 'upload_files']);
        self::assertSame(422, $neither['status'], (string) json_encode($neither['body']));
        self::assertSame('joos.validation_failed', $neither['body']['code'] ?? null);

        $both = $this->call(
            self::GRANT,
            ['capability' => 'upload_files', 'role' => 'administrator', 'user' => self::$subscriber['id']],
        );
        self::assertSame(422, $both['status'], (string) json_encode($both['body']));
    }

    /**
     * One throw-away role to change, so no test touches a role WordPress ships.
     */
    private function role(string $purpose): string
    {
        $slug = 'joos131_' . $purpose . '_' . self::$run;
        $created = $this->call(self::ROLE_CREATE, ['slug' => $slug, 'name' => 'JOOWP-131 ' . $purpose]);
        self::assertSame(200, $created['status'], (string) json_encode($created['body']));

        return $slug;
    }

    /**
     * The audit row of one answer, proved to name the caller, the capability and the
     * target the call was about.
     *
     * @param array{status: int, headers: array<string, string>, body: array<mixed>} $response
     * @param list<string> $names what the context must mention: the target and the capability
     */
    private function assertAudited(array $response, string $capability, string $result, array $names): void
    {
        $meta = $response['body']['meta'] ?? null;
        self::assertIsArray($meta);
        $requestId = $meta['request_id'] ?? null;
        self::assertIsString($requestId);

        $rows = Site::evaluate(
            '$requestId = ' . var_export($requestId, true) . ";\n"
            . <<<'PHP'
            require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';
            $repository = new \JOOservices\Core\Persistence\Repository\AuditRepository(
                new \JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase(),
            );
            joos_result(['rows' => $repository->byRequestId($requestId)]);
            PHP,
        );
        $found = $rows['rows'] ?? null;
        self::assertIsArray($found);
        self::assertCount(1, $found);
        $row = $found[0];
        self::assertIsArray($row);

        self::assertSame($capability, $row['capability']);
        self::assertSame($result, $row['result']);
        self::assertSame('application_password:' . self::$administrator['id'], $row['actor']);
        $context = $row['context'] ?? null;
        self::assertIsString($context);

        foreach ($names as $name) {
            self::assertStringContainsString($name, $context);
        }
    }

    /**
     * Whether WordPress itself gives the role the capability.
     */
    private function roleHolds(string $slug, string $capability): bool
    {
        $answer = Site::evaluate(
            '$slug = ' . var_export($slug, true) . ';$cap = ' . var_export($capability, true) . ";\n"
            . <<<'PHP'
            $role = get_role($slug);
            joos_result(['holds' => $role !== null && $role->has_cap($cap)]);
            PHP,
        );

        return ($answer['holds'] ?? null) === true;
    }

    /**
     * What the user holds: in their own right, in effect, and which roles they have, so a
     * change to one person can be shown not to have moved their role.
     *
     * @return array{own: bool, effective: bool, roles: list<string>}
     */
    private function userHolds(int $id, string $capability): array
    {
        $answer = Site::evaluate(
            '$id = ' . var_export($id, true) . ';$cap = ' . var_export($capability, true) . ";\n"
            . <<<'PHP'
            $user = get_userdata($id);
            joos_result([
                'own' => ($user->caps[$cap] ?? false) === true,
                'effective' => user_can($user, $cap),
                'roles' => array_values($user->roles),
            ]);
            PHP,
        );

        /** @var array{own: bool, effective: bool, roles: list<string>} $held */
        $held = [
            'own' => ($answer['own'] ?? null) === true,
            'effective' => ($answer['effective'] ?? null) === true,
            'roles' => is_array($answer['roles'] ?? null) ? array_values($answer['roles']) : [],
        ];

        return $held;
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
        $user = $as ?? self::$administrator;
        $headers = [
            'Accept: application/json, application/problem+json',
            'Authorization: Basic ' . base64_encode($user['login'] . ':' . $user['password']),
        ];
        $options = [
            'method' => $body === null ? 'GET' : 'POST',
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
