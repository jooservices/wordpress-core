<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-128 on a disposable WordPress: meta.list@v1 answers the keys an object
 * holds with their registered and protected flags, one signed-cursor page at a
 * time, and meta.delete@v1 removes a whole key or one value of a multi-value key.
 * A missing key is nothing deleted rather than a missing object.
 */
final class MetaListAndDeleteTest extends TestCase
{
    private const LIST_ROUTE = '/wp-json/joos/v1/capabilities/meta/list/v1';

    private const DELETE_ROUTE = '/wp-json/joos/v1/capabilities/meta/delete/v1';

    /** @var array{id: int, login: string, password: string} */
    private static array $administrator;

    /** @var array{id: int, login: string, password: string} */
    private static array $subscriber;

    private static int $postId;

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
                $login = 'joos128-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos128']);
                $users[$role] = ['id' => $id, 'login' => $login, 'password' => $password[0]];
            }
            $postId = wp_insert_post([
                'post_title' => 'JOOWP-128 ' . $run,
                'post_status' => 'publish',
                'post_type' => 'post',
            ]);
            if (!is_int($postId) || $postId < 1) {
                throw new RuntimeException('Could not create a post.');
            }
            joos_result([
                'administrator' => $users['administrator'],
                'subscriber' => $users['subscriber'],
                'post' => $postId,
            ]);
            PHP,
        );
        self::$administrator = self::user($created['administrator'] ?? null);
        self::$subscriber = self::user($created['subscriber'] ?? null);
        self::$postId = self::id($created['post'] ?? null);
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testTheListRouteAnswersTheKeysInOrderWithTheirFlags(): void
    {
        Site::evaluate(
            '$postId = ' . var_export(self::$postId, true) . ";\n"
            . <<<'PHP'
            add_metadata('post', $postId, 'joos_zeta', 'last');
            add_metadata('post', $postId, '_joos_hidden_note', 'secret');
            add_metadata('post', $postId, 'joos_alpha', 'first');
            // Publishing seeds these two internal keys; the answer is about the keys
            // the test wrote, so they go before the page is read.
            delete_metadata('post', $postId, '_encloseme');
            delete_metadata('post', $postId, '_pingme');
            joos_result([]);
            PHP,
        );

        $response = $this->get(self::query('post', self::$postId), self::$administrator);

        self::assertSame(200, $response['status'], (string) json_encode($response['body']));
        $data = $response['body']['data'] ?? null;
        self::assertIsArray($data);
        self::assertNull($data['next'] ?? null);
        $items = $data['items'] ?? null;
        self::assertIsArray($items);
        $keys = array_column($items, 'key');
        self::assertSame(['_joos_hidden_note', 'joos_alpha', 'joos_zeta'], $keys);

        $byKey = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            $key = $item['key'] ?? null;
            self::assertIsString($key);
            $byKey[$key] = [$item['registered'] ?? null, $item['protected'] ?? null];
        }

        self::assertSame([false, true], $byKey['_joos_hidden_note']);
        self::assertSame([false, false], $byKey['joos_alpha']);
    }

    public function testTheListPagesThroughEveryKeyWithASignedCursor(): void
    {
        $result = Site::evaluate(
            '$postId = ' . var_export(self::$postId, true) . ";\n"
            . <<<'PHP'
            $thisId = wp_insert_post([
                'post_title' => 'JOOWP-128 pages',
                'post_status' => 'publish',
                'post_type' => 'post',
            ]);
            if (!is_int($thisId) || $thisId < 1) {
                throw new RuntimeException('Could not create the paging post.');
            }
            foreach (['e', 'a', 'd', 'b', 'c'] as $name) {
                add_metadata('post', $thisId, 'joos_page_' . $name, $name);
            }

            delete_metadata('post', $thisId, '_encloseme');
            delete_metadata('post', $thisId, '_pingme');
            $container = \JOOservices\Core\Kernel\Kernel::container();
            $contract = $container->get(\JOOservices\Core\Capability\Registry\CapabilityRegistry::class)
                ->resolve(\JOOservices\Core\Capability\Contract\CapabilityKey::fromString('meta.list@v1'));
            $paged = new \JOOservices\Core\Capability\Pagination\PagedExecution(
                $container->get(\JOOservices\Core\Capability\Pipeline\CapabilityExecution::class),
                $container->get(\JOOservices\Core\Capability\Pagination\CursorSigner::class),
            );
            $seen = [];
            $cursor = null;
            $pages = 0;

            do {
                $input = ['object_type' => 'post', 'object_id' => $thisId, 'pageSize' => 2];

                if ($cursor !== null) {
                    $input['cursor'] = $cursor;
                }

                $response = $paged->process(new \JOOservices\Core\Capability\Pipeline\PipelineContext(
                    $contract,
                    $input,
                    'joos128-page',
                ));

                if ($response->problemCode !== null) {
                    throw new RuntimeException($response->problemCode);
                }

                $body = $response->body;

                if (!is_array($body)) {
                    throw new RuntimeException('The list answered no page.');
                }

                foreach ($body['items'] as $item) {
                    if (!is_array($item) || !is_string($item['key'] ?? null)) {
                        throw new RuntimeException('The list answered a key that is not a string.');
                    }

                    $seen[] = $item['key'];
                }

                $cursor = $body['next'];
                ++$pages;
            } while (is_string($cursor) && $pages < 10);

            joos_result(['keys' => $seen, 'pages' => $pages, 'cursor' => $cursor, 'post' => $thisId]);
            PHP,
        );

        $keys = $result['keys'] ?? null;
        self::assertIsArray($keys);
        self::assertSame(
            ['joos_page_a', 'joos_page_b', 'joos_page_c', 'joos_page_d', 'joos_page_e'],
            $keys,
        );
        self::assertSame(3, $result['pages'] ?? null);
        self::assertNull($result['cursor'] ?? null);
    }

    public function testTheDeleteRouteRemovesTheWholeKey(): void
    {
        Site::evaluate(
            '$postId = ' . var_export(self::$postId, true) . ";\n"
            . "add_metadata('post', \$postId, 'joos_whole', 'remove me');\n"
            . 'joos_result([]);',
        );

        $response = $this->post([
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_whole',
        ]);

        self::assertSame(200, $response['status'], (string) json_encode($response['body']));
        self::assertSame([
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_whole',
            'scope' => 'key',
            'value' => null,
            'deleted' => true,
        ], $response['body']['data'] ?? null);
        self::assertFalse($this->holds('post', self::$postId, 'joos_whole'));
    }

    public function testTheDeleteRouteRemovesOneValueAndLeavesTheRest(): void
    {
        Site::evaluate(
            '$postId = ' . var_export(self::$postId, true) . ";\n"
            . "add_metadata('post', \$postId, 'joos_multi', 'Ada', false);\n"
            . "add_metadata('post', \$postId, 'joos_multi', 'Grace', false);\n"
            . 'joos_result([]);',
        );

        $response = $this->post([
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_multi',
            'value' => 'Ada',
        ]);

        self::assertSame(200, $response['status'], (string) json_encode($response['body']));
        self::assertSame([
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_multi',
            'scope' => 'value',
            'value' => 'Ada',
            'deleted' => true,
        ], $response['body']['data'] ?? null);

        $stored = Site::evaluate(
            '$postId = ' . var_export(self::$postId, true) . ";\n"
            . "joos_result(['values' => get_metadata('post', \$postId, 'joos_multi', false)]);",
        );
        self::assertSame(['Grace'], $stored['values'] ?? null);
    }

    public function testAMissingKeyIsNothingDeletedRatherThanNotFound(): void
    {
        $response = $this->post([
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_absent',
        ]);

        self::assertSame(200, $response['status'], (string) json_encode($response['body']));
        $data = $response['body']['data'] ?? null;
        self::assertIsArray($data);
        self::assertSame('key', $data['scope'] ?? null);
        self::assertFalse($data['deleted'] ?? true);
        self::assertFalse($this->holds('post', self::$postId, 'joos_absent'));
    }

    public function testAnObjectThatDoesNotExistIsNotFound(): void
    {
        $response = $this->post([
            'object_type' => 'post',
            'object_id' => 99999999,
            'key' => 'joos_orphan',
        ]);

        self::assertSame(404, $response['status'], (string) json_encode($response['body']));
        self::assertSame('joos.not_found', $response['body']['code'] ?? null);
    }

    public function testAnUnknownObjectTypeIsAValidationFailure(): void
    {
        $list = $this->get(
            self::LIST_ROUTE . '?object_type=blog&object_id=' . self::$postId,
            self::$administrator,
        );
        $delete = $this->post([
            'object_type' => 'blog',
            'object_id' => self::$postId,
            'key' => 'joos_note',
        ]);

        self::assertSame(422, $list['status'], (string) json_encode($list['body']));
        self::assertSame('joos.validation_failed', $list['body']['code'] ?? null);
        self::assertSame(422, $delete['status'], (string) json_encode($delete['body']));
        self::assertSame('joos.validation_failed', $delete['body']['code'] ?? null);
    }

    public function testAValueWordPressTreatsAsNoValueIsRefusedRatherThanWideningTheDelete(): void
    {
        Site::evaluate(
            '$postId = ' . var_export(self::$postId, true) . ";\n"
            . "add_metadata('post', \$postId, 'joos_untargetable', 'must stay');\n"
            . 'joos_result([]);',
        );

        foreach ([null, '', false] as $value) {
            $response = $this->post([
                'object_type' => 'post',
                'object_id' => self::$postId,
                'key' => 'joos_untargetable',
                'value' => $value,
            ]);

            self::assertSame(422, $response['status'], (string) json_encode($response['body']));
            self::assertSame('joos.validation_failed', $response['body']['code'] ?? null);
        }

        self::assertTrue($this->holds('post', self::$postId, 'joos_untargetable'));
    }

    public function testASubscriberAndAnAnonymousCallerAreRefused(): void
    {
        $subscriberList = $this->get(self::query('post', self::$postId), self::$subscriber);
        $anonymousList = $this->get(self::query('post', self::$postId), null);
        $subscriberDelete = $this->request('POST', self::DELETE_ROUTE, self::$subscriber, [
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_whole',
        ]);
        $anonymousDelete = $this->request('POST', self::DELETE_ROUTE, null, [
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_whole',
        ]);

        self::assertSame(403, $subscriberList['status']);
        self::assertSame('joos.forbidden', $subscriberList['body']['code'] ?? null);
        self::assertSame(401, $anonymousList['status']);
        self::assertSame('joos.unauthenticated', $anonymousList['body']['code'] ?? null);
        self::assertSame(403, $subscriberDelete['status']);
        self::assertSame('joos.forbidden', $subscriberDelete['body']['code'] ?? null);
        self::assertSame(401, $anonymousDelete['status']);
        self::assertSame('joos.unauthenticated', $anonymousDelete['body']['code'] ?? null);
    }

    public function testAProtectedKeyIsRefusedWhenTheHandlerIsAskedWithoutThePolicy(): void
    {
        Site::evaluate(
            '$postId = ' . var_export(self::$postId, true) . ";\n"
            . "add_metadata('post', \$postId, '_joos_delete_hidden', 'must stay');\n"
            . 'joos_result([]);',
        );

        $result = Site::evaluate(
            '$postId = ' . var_export(self::$postId, true) . ";\n"
            . <<<'PHP'
            $handler = \JOOservices\Core\Kernel\Kernel::container()->get(
                \JOOservices\Core\Meta\MetaDeleteHandler::class,
            );
            $code = null;

            try {
                $handler->handle([
                    'object_type' => 'post',
                    'object_id' => $postId,
                    'key' => '_joos_delete_hidden',
                ]);
            } catch (\JOOservices\Core\Error\ProblemException $refusal) {
                $code = $refusal->problemCode();
            }

            joos_result([
                'code' => $code,
                'exists' => metadata_exists('post', $postId, '_joos_delete_hidden'),
            ]);
            PHP,
        );

        self::assertSame('joos.meta.protected', $result['code'] ?? null);
        self::assertTrue($result['exists'] ?? false);
    }

    public function testTheCliListsAndDeletesTheSameWay(): void
    {
        Site::evaluate(
            '$postId = ' . var_export(self::$postId, true) . ";\n"
            . "add_metadata('post', \$postId, 'joos_cli_list', 'listed');\n"
            . "add_metadata('post', \$postId, 'joos_cli_delete', 'removed');\n"
            . 'joos_result([]);',
        );
        $listed = Site::evaluate(self::runCli('meta.list@v1', [
            'object_type' => 'post',
            'object_id' => (string) self::$postId,
        ]));
        $listBody = $listed['body'] ?? null;

        $listedOutput = $listed['output'] ?? null;
        self::assertSame(0, $listed['exitCode'] ?? null, is_string($listedOutput) ? $listedOutput : '');
        self::assertIsArray($listBody);
        $items = $listBody['items'] ?? null;
        self::assertIsArray($items);
        self::assertContains('joos_cli_list', array_column($items, 'key'));

        $deleted = Site::evaluate(self::runCli('meta.delete@v1', [
            'object_type' => 'post',
            'object_id' => (string) self::$postId,
            'key' => 'joos_cli_delete',
        ]));

        $deletedOutput = $deleted['output'] ?? null;
        self::assertSame(0, $deleted['exitCode'] ?? null, is_string($deletedOutput) ? $deletedOutput : '');
        self::assertSame([
            'object_type' => 'post',
            'object_id' => self::$postId,
            'key' => 'joos_cli_delete',
            'scope' => 'key',
            'value' => null,
            'deleted' => true,
        ], $deleted['body'] ?? null);
        self::assertFalse($this->holds('post', self::$postId, 'joos_cli_delete'));
    }

    private function holds(string $type, int $id, string $key): bool
    {
        $result = Site::evaluate(
            '$type = ' . var_export($type, true) . ";\n"
            . '$id = ' . var_export($id, true) . ";\n"
            . '$key = ' . var_export($key, true) . ";\n"
            . "joos_result(['exists' => metadata_exists(\$type, \$id, \$key)]);",
        );

        return ($result['exists'] ?? null) === true;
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

    private static function query(string $type, int $id): string
    {
        return self::LIST_ROUTE
            . '?object_type=' . rawurlencode($type)
            . '&object_id=' . $id;
    }

    /**
     * @param array<string, mixed> $body
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function post(array $body): array
    {
        return $this->request('POST', self::DELETE_ROUTE, self::$administrator, $body);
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
