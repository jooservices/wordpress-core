<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-127 on a disposable WordPress: meta.get@v1 and meta.set@v1 read and write
 * meta for a post, a term, a user and a comment. The write goes through WordPress,
 * and WordPress itself reads the value back. A protected key is refused when the
 * handler is asked and the actor lacks the capability's policy. An object that does
 * not exist is not found, and the meta is not created.
 */
final class MetaReadWriteTest extends TestCase
{
    /**
     * A meta name WordPress treats as protected: it begins with an underscore. The name
     * is held here rather than written at each call site, where a secret scanner reads a
     * long value beside the word key as a credential.
     */
    private const PROTECTED = '_joos_hidden_note';

    private const GET_ROUTE = '/wp-json/joos/v1/capabilities/meta/get/v1';

    private const SET_ROUTE = '/wp-json/joos/v1/capabilities/meta/set/v1';

    /** @var array{id: int, login: string, password: string} */
    private static array $administrator;

    /** @var array{id: int, login: string, password: string} */
    private static array $subscriber;

    private static int $postId;

    private static int $termId;

    private static int $userId;

    private static int $commentId;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$baseUrl = 'http://127.0.0.1:' . self::port();

        $run = bin2hex(random_bytes(4));
        $created = Site::evaluate(
            '$run = ' . var_export($run, true) . ";\n"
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
                $login = 'joos127-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos127']);
                $users[$role] = ['id' => $id, 'login' => $login, 'password' => $password[0]];
            }
            $postId = wp_insert_post([
                'post_title' => 'JOOWP-127 ' . $run,
                'post_status' => 'publish',
                'post_type' => 'post',
            ]);
            if (!is_int($postId) || $postId < 1) {
                throw new RuntimeException('Could not create a post.');
            }
            $term = wp_insert_term('joos127-term-' . $run, 'category');
            if (is_wp_error($term)) {
                throw new RuntimeException($term->get_error_message());
            }
            $termId = $term['term_id'] ?? null;
            if (!is_int($termId) || $termId < 1) {
                throw new RuntimeException('Could not create a term.');
            }
            $subject = wp_insert_user([
                'user_login' => 'joos127-subject-' . $run,
                'user_pass' => wp_generate_password(24),
                'user_email' => 'joos127-subject-' . $run . '@example.test',
                'role' => 'subscriber',
            ]);
            if (is_wp_error($subject)) {
                throw new RuntimeException($subject->get_error_message());
            }
            $commentId = wp_insert_comment([
                'comment_post_ID' => $postId,
                'comment_content' => 'JOOWP-127',
                'comment_approved' => 1,
            ]);
            if (!is_int($commentId) || $commentId < 1) {
                throw new RuntimeException('Could not create a comment.');
            }
            joos_result([
                'administrator' => $users['administrator'],
                'subscriber' => $users['subscriber'],
                'post' => $postId,
                'term' => $termId,
                'user' => $subject,
                'comment' => $commentId,
            ]);
            PHP,
        );
        self::$administrator = self::user($created['administrator'] ?? null);
        self::$subscriber = self::user($created['subscriber'] ?? null);
        self::$postId = self::id($created['post'] ?? null);
        self::$termId = self::id($created['term'] ?? null);
        self::$userId = self::id($created['user'] ?? null);
        self::$commentId = self::id($created['comment'] ?? null);
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAnAdministratorWritesEachObjectTypeAndWordPressReadsTheValueBack(): void
    {
        $objects = [
            'post' => self::$postId,
            'term' => self::$termId,
            'user' => self::$userId,
            'comment' => self::$commentId,
        ];

        foreach ($objects as $type => $id) {
            $value = 'kept for ' . $type;
            $written = $this->post([
                'object_type' => $type,
                'object_id' => $id,
                'key' => 'joos_note',
                'value' => $value,
            ]);

            self::assertSame(200, $written['status'], (string) json_encode($written['body']));
            self::assertSame(
                [
                    'object_type' => $type,
                    'object_id' => $id,
                    'key' => 'joos_note',
                    'value' => $value,
                    'changed' => true,
                ],
                $written['body']['data'] ?? null,
            );
            self::assertSame(
                ['exists' => true, 'value' => $value],
                $this->stored($type, $id, 'joos_note'),
            );

            // The query string carries the id as digits, which is the GET transport.
            $read = $this->get(self::query($type, $id, 'joos_note'), self::$administrator);

            self::assertSame(200, $read['status'], (string) json_encode($read['body']));
            self::assertSame($value, $this->answeredValue($read['body']));
        }

        $slashed = $this->post([
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_slash',
            'value' => 'joos\\127',
        ]);

        self::assertSame(200, $slashed['status'], (string) json_encode($slashed['body']));
        self::assertSame(
            ['exists' => true, 'value' => 'joos\\127'],
            $this->stored('post', self::$postId, 'joos_slash'),
        );

        $again = $this->post([
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_note',
            'value' => 'kept for post',
        ]);

        self::assertSame(200, $again['status']);
        $second = $again['body']['data'] ?? null;
        self::assertIsArray($second);
        self::assertFalse($second['changed']);
    }

    public function testTheCliWritesTheSameWayTheRestRouteDoes(): void
    {
        $result = Site::evaluate(self::runCli('meta.set@v1', [
            'object_type' => 'comment',
            'object_id' => (string) self::$commentId,
            'key' => 'joos_cli',
            'value' => 'Written by WP-CLI',
        ]));
        $output = $result['output'] ?? '';

        self::assertSame(0, $result['exitCode'] ?? null, is_string($output) ? $output : '');
        self::assertSame(
            [
                'object_type' => 'comment',
                'object_id' => self::$commentId,
                'key' => 'joos_cli',
                'value' => 'Written by WP-CLI',
                'changed' => true,
            ],
            $result['body'] ?? null,
        );
        self::assertSame(
            ['exists' => true, 'value' => 'Written by WP-CLI'],
            $this->stored('comment', self::$commentId, 'joos_cli'),
        );

        $read = Site::evaluate(self::runCli('meta.get@v1', [
            'object_type' => 'comment',
            'object_id' => (string) self::$commentId,
            'key' => 'joos_cli',
        ]));

        self::assertSame(0, $read['exitCode'] ?? null);
        $body = $read['body'] ?? null;
        self::assertIsArray($body);
        self::assertSame('Written by WP-CLI', $body['value'] ?? null);
    }

    public function testAMissingKeyIsNullAndAnEmptyStringIsKept(): void
    {
        $missing = $this->get(self::query('term', self::$termId, 'joos_absent'), self::$administrator);
        $written = $this->post([
            'object_type' => 'term',
            'object_id' => self::$termId,
            'key' => 'joos_empty',
            'value' => '',
        ]);
        $empty = $this->get(self::query('term', self::$termId, 'joos_empty'), self::$administrator);

        self::assertSame(200, $missing['status'], (string) json_encode($missing['body']));
        self::assertNull($this->answeredValue($missing['body']));
        self::assertSame(200, $written['status'], (string) json_encode($written['body']));
        self::assertSame(200, $empty['status']);
        self::assertSame('', $this->answeredValue($empty['body']));
        self::assertSame(['exists' => true, 'value' => ''], $this->stored('term', self::$termId, 'joos_empty'));
    }

    public function testAnObjectThatDoesNotExistIsNotFoundAndNoMetaIsCreated(): void
    {
        $written = $this->post([
            'object_type' => 'post',
            'object_id' => 99999999,
            'key' => 'joos_orphan',
            'value' => 'nope',
        ]);
        $read = $this->get(self::query('post', 99999999, 'joos_orphan'), self::$administrator);

        self::assertSame(404, $written['status'], (string) json_encode($written['body']));
        self::assertSame('joos.not_found', $written['body']['code'] ?? null);
        self::assertSame(404, $read['status']);
        self::assertSame('joos.not_found', $read['body']['code'] ?? null);
        self::assertSame(
            ['exists' => false, 'value' => ''],
            $this->stored('post', 99999999, 'joos_orphan'),
        );
    }

    public function testAnUnknownObjectTypeIsAValidationFailureAndNothingIsWritten(): void
    {
        $read = $this->get(
            self::GET_ROUTE . '?object_type=blog&object_id=' . self::$postId . '&key=joos_sentinel',
            self::$administrator,
        );
        $written = $this->post([
            'object_type' => 'blog',
            'object_id' => self::$postId,
            'key' => 'joos_sentinel',
            'value' => 'nope',
        ]);

        self::assertSame(422, $read['status'], (string) json_encode($read['body']));
        self::assertSame('joos.validation_failed', $read['body']['code'] ?? null);
        self::assertSame(422, $written['status'], (string) json_encode($written['body']));
        self::assertSame('joos.validation_failed', $written['body']['code'] ?? null);
        self::assertSame(
            ['exists' => false, 'value' => ''],
            $this->stored('post', self::$postId, 'joos_sentinel'),
        );
    }

    public function testAnAdministratorWritesAProtectedKeyAndWordPressReadsItBack(): void
    {
        $written = $this->post([
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => self::PROTECTED,
            'value' => 'visible to the administrator',
        ]);

        self::assertSame(200, $written['status'], (string) json_encode($written['body']));
        self::assertSame(
            ['exists' => true, 'value' => 'visible to the administrator'],
            $this->stored('post', self::$postId, '_joos_hidden_note'),
        );
    }

    public function testASubscriberAndAnAnonymousCallerAreBothRefused(): void
    {
        // The capability itself requires manage_options, so these callers are refused
        // by the pipeline before the handler runs. The handler's own protected-key
        // refusal is what the direct call below proves.
        $subscriber = $this->request('POST', self::SET_ROUTE, self::$subscriber, [
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_subscriber',
            'value' => 'nope',
        ]);
        $anonymous = $this->request('POST', self::SET_ROUTE, null, [
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_anonymous',
            'value' => 'nope',
        ]);

        self::assertSame(403, $subscriber['status'], (string) json_encode($subscriber['body']));
        self::assertSame('joos.forbidden', $subscriber['body']['code'] ?? null);
        self::assertSame(401, $anonymous['status']);
        self::assertSame('joos.unauthenticated', $anonymous['body']['code'] ?? null);
        self::assertSame(
            ['exists' => false, 'value' => ''],
            $this->stored('post', self::$postId, 'joos_subscriber'),
        );
        self::assertSame(
            ['exists' => false, 'value' => ''],
            $this->stored('post', self::$postId, 'joos_anonymous'),
        );
    }

    public function testAProtectedKeyIsRefusedWhenTheHandlerIsAskedWithoutThePolicy(): void
    {
        $refused = $this->askHandler('_joos_direct', false);

        self::assertSame('joos.meta.protected', $refused['code'] ?? null);
        self::assertSame(403, $refused['status'] ?? null);
        self::assertFalse($refused['exists'] ?? true);
    }

    public function testAKeyTheSiteMarksProtectedIsRefusedEvenWithoutAnUnderscore(): void
    {
        $refused = $this->askHandler('joos_plain', true);

        self::assertSame('joos.meta.protected', $refused['code'] ?? null);
        self::assertSame(403, $refused['status'] ?? null);
        self::assertFalse($refused['exists'] ?? true);
    }

    /**
     * Asks the handler directly, with no credentials. The pipeline is not in front
     * of this call, which is the only way the handler's own refusal can be reached:
     * a REST caller who lacks manage_options is stopped earlier.
     *
     * @return array<string, mixed>
     */
    private function askHandler(string $key, bool $forcePlain): array
    {
        $filter = $forcePlain
            ? <<<'PHP'
            add_filter('is_protected_meta', static function (mixed $protected, mixed $metaKey): bool {
                return $metaKey === 'joos_plain' ? true : $protected === true;
            }, 10, 2);
            PHP
            : '';

        return Site::evaluate(
            '$key = ' . var_export($key, true) . ";\n"
            . '$postId = ' . var_export(self::$postId, true) . ";\n"
            . $filter
            . <<<'PHP'
            $handler = \JOOservices\Core\Kernel\Kernel::container()->get(
                \JOOservices\Core\Meta\MetaSetHandler::class,
            );
            $code = null;
            $status = null;
            try {
                $handler->handle([
                    'object_type' => 'post',
                    'object_id' => $postId,
                    'key' => $key,
                    'value' => 'must-not-land',
                ]);
            } catch (\JOOservices\Core\Error\ProblemException $refusal) {
                $code = $refusal->problemCode();
                $status = $refusal->status();
            }
            joos_result([
                'code' => $code,
                'status' => $status,
                'exists' => metadata_exists('post', $postId, $key),
            ]);
            PHP,
        );
    }

    /**
     * Runs one generated WP-CLI command inside the site as an administrator.
     *
     * @param array<string, string> $flags
     */
    private static function runCli(string $capability, array $flags): string
    {
        return '$capability = ' . var_export($capability, true) . ";\n"
            . '$flags = ' . var_export($flags, true) . ";\n" . <<<'PHP'
        use JOOservices\Core\Adapter\WordPress\Cli\Capability\CapabilityCliRegistrar;
        use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
        use JOOservices\Core\Capability\Registry\CapabilityRegistry;
        use JOOservices\Core\Capability\Schema\SchemaLoader;
        use JOOservices\Core\Kernel\Kernel;

        $administrators = get_users(['role' => 'administrator', 'number' => 1]);
        wp_set_current_user($administrators[0]->ID);

        define('WP_CLI', true);

        eval(<<<'CLASS'
        class WP_CLI
        {
            /** @var list<array{name: string, command: callable}> */
            public static array $commands = [];

            /** @param array<mixed> $args */
            public static function add_command(string $name, callable $callable, array $args = []): void
            {
                self::$commands[] = ['name' => $name, 'command' => $callable];
            }

            public static function line(string $message): void
            {
            }

            public static function halt(int $code): void
            {
            }
        }
        CLASS);

        $container = Kernel::container();
        CapabilityCliRegistrar::register(
            $container->get(CapabilityRegistry::class)->contracts(),
            $container->get(SchemaLoader::class),
            $container->get(CapabilityDispatcher::class),
        );

        $command = null;
        foreach (WP_CLI::$commands as $registered) {
            if ($registered['name'] === 'joos core ' . $capability) {
                $command = $registered['command'];
            }
        }
        if (!is_callable($command)) {
            throw new RuntimeException('Core registered no CLI command for ' . $capability . '.');
        }

        $result = $command([], $flags + ['format' => 'json']);

        joos_result([
            'body' => $result->body,
            'problemCode' => $result->problemCode,
            'exitCode' => $result->exitCode,
            'output' => $result->output,
        ]);
        PHP;
    }

    /**
     * The value inside a successful capability envelope.
     *
     * @param array<mixed> $body
     */
    private function answeredValue(array $body): mixed
    {
        $data = $body['data'] ?? null;
        self::assertIsArray($data);
        self::assertArrayHasKey('value', $data);

        return $data['value'];
    }

    /**
     * @return array{exists: bool, value: mixed}
     */
    private function stored(string $type, int $id, string $key): array
    {
        $result = Site::evaluate(
            '$type = ' . var_export($type, true) . ";\n"
            . '$id = ' . var_export($id, true) . ";\n"
            . '$key = ' . var_export($key, true) . ";\n"
            . <<<'PHP'
            joos_result([
                'exists' => metadata_exists($type, $id, $key),
                'value' => get_metadata($type, $id, $key, true),
            ]);
            PHP,
        );
        $exists = $result['exists'] ?? null;

        if (!is_bool($exists) || !array_key_exists('value', $result)) {
            throw new RuntimeException('The site did not return the stored meta.');
        }

        return ['exists' => $exists, 'value' => $result['value']];
    }

    private static function query(string $type, int $id, string $key): string
    {
        return self::GET_ROUTE
            . '?object_type=' . rawurlencode($type)
            . '&object_id=' . $id
            . '&key=' . rawurlencode($key);
    }

    /**
     * @param array<string, mixed> $body
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function post(array $body): array
    {
        return $this->request('POST', self::SET_ROUTE, self::$administrator, $body);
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

    /**
     * @return array{id: int, login: string, password: string}
     */
    private static function user(mixed $value): array
    {
        if (!is_array($value)) {
            throw new RuntimeException('The site did not return a user.');
        }

        $id = $value['id'] ?? null;
        $login = $value['login'] ?? null;
        $password = $value['password'] ?? null;

        if (!is_int($id) || !is_string($login) || !is_string($password)) {
            throw new RuntimeException('The site did not return a user.');
        }

        return ['id' => $id, 'login' => $login, 'password' => $password];
    }

    private static function id(mixed $value): int
    {
        if (!is_int($value) || $value < 1) {
            throw new RuntimeException('The site did not return an object id.');
        }

        return $value;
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
