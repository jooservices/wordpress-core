<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-140 on a disposable WordPress: the ETag a read reports, the 304 a conditional read
 * gets back, and a guarded write judged against the state it is about to change.
 *
 * The ETag must be a function of the state and of nothing else, which only a second
 * process can prove: each HTTP call below is its own PHP process, and the value a write in
 * one process compares is the value a read in another process reported. A guarded write is
 * dispatched inside the site, over the real settings reader and writer, because no shipped
 * capability declares ConditionalWrite yet and the option afterwards is the only honest
 * evidence that a refused write stored nothing.
 */
final class ConditionalRequestsTest extends TestCase
{
    private const READ = '/wp-json/joos/v1/capabilities/settings/get/v1?key=blogdescription';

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
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            update_option('blogdescription', 'The state a conditional request is about');
            $login = 'joos140-admin-' . $run;
            $id = wp_insert_user([
                'user_login' => $login,
                'user_pass' => wp_generate_password(24),
                'user_email' => $login . '@example.test',
                'role' => 'administrator',
            ]);
            if (is_wp_error($id)) {
                throw new RuntimeException($id->get_error_message());
            }
            $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos140']);
            joos_result(['id' => $id, 'login' => $login, 'password' => $password[0]]);
            PHP);
        self::$administrator = $administrator;
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAReadCarriesAnEtagThatIsTheSameInAnotherProcess(): void
    {
        $first = $this->get(self::READ);
        $second = $this->get(self::READ);

        self::assertSame(200, $first['status'], (string) json_encode($first['body']));
        $etag = $first['headers']['etag'] ?? null;
        self::assertIsString($etag);
        // A strong validator, quoted, as HTTP asks for one.
        self::assertMatchesRegularExpression('/^"[0-9a-f]{64}"$/', $etag);
        // Each call is its own PHP process, so an ETag that was derived from anything
        // but the state would differ here.
        self::assertSame($etag, $second['headers']['etag'] ?? null);
    }

    public function testTheEtagChangesWithTheStateAndOnlyWithIt(): void
    {
        $before = $this->get(self::READ)['headers']['etag'] ?? null;
        self::assertIsString($before);

        Site::evaluate("update_option('blogdescription', 'Changed');\njoos_result(['ok' => true]);");
        $after = $this->get(self::READ)['headers']['etag'] ?? null;
        self::assertIsString($after);
        self::assertNotSame($before, $after);

        // Back to the first state: the same state must give the first value again, which
        // a validator carrying a timestamp or a counter could not do.
        Site::evaluate(
            "update_option('blogdescription', 'The state a conditional request is about');\n"
            . "joos_result(['ok' => true]);",
        );
        self::assertSame($before, $this->get(self::READ)['headers']['etag'] ?? null);
    }

    public function testAConditionalReadOfUnchangedStateIs304WithNoBody(): void
    {
        $etag = $this->get(self::READ)['headers']['etag'] ?? null;
        self::assertIsString($etag);

        $notModified = $this->get(self::READ, ['If-None-Match: ' . $etag]);

        self::assertSame(304, $notModified['status']);
        self::assertSame('', $notModified['raw']);
        self::assertSame($etag, $notModified['headers']['etag'] ?? null);
        self::assertArrayHasKey('x-request-id', $notModified['headers']);
    }

    public function testAConditionalReadOfAnEtagThatIsNoLongerCurrentAnswersTheState(): void
    {
        $never = '"' . str_repeat('0', 64) . '"';
        $answered = $this->get(self::READ, ['If-None-Match: ' . $never]);

        self::assertSame(200, $answered['status']);
        self::assertSame(
            ['key' => 'blogdescription', 'value' => 'The state a conditional request is about'],
            $answered['body']['data'] ?? null,
        );
    }

    public function testAGuardedWriteIsRefusedWithoutIfMatchAndStoresNothing(): void
    {
        $refused = $this->guardedWrite('Written without a precondition', null);

        self::assertSame('joos.etag.required', $refused['code']);
        self::assertSame(428, $refused['status']);
        self::assertSame('The state a conditional request is about', $refused['stored']);
    }

    public function testAGuardedWriteIsRefusedWithAStaleIfMatchAndStoresNothing(): void
    {
        $stale = $this->get(self::READ)['headers']['etag'] ?? null;
        self::assertIsString($stale);
        Site::evaluate(
            "update_option('blogdescription', 'Someone else got there first');\n"
            . "joos_result(['ok' => true]);",
        );

        try {
            $refused = $this->guardedWrite('Written over somebody', $stale);

            self::assertSame('joos.conflict', $refused['code']);
            self::assertSame(409, $refused['status']);
            // The whole point: the other writer's value is still there.
            self::assertSame('Someone else got there first', $refused['stored']);
        } finally {
            Site::evaluate(
                "update_option('blogdescription', 'The state a conditional request is about');\n"
                . "joos_result(['ok' => true]);",
            );
        }
    }

    public function testAGuardedWriteWithTheEtagAReadReportedProceeds(): void
    {
        // The ETag comes from a REST read in its own process; the write happens in
        // another, which is what makes this the cross-process proof of AC1.
        $etag = $this->get(self::READ)['headers']['etag'] ?? null;
        self::assertIsString($etag);

        try {
            $written = $this->guardedWrite('Written with the right precondition', $etag);

            self::assertNull($written['code'], (string) json_encode($written));
            self::assertSame('Written with the right precondition', $written['stored']);
        } finally {
            Site::evaluate(
                "update_option('blogdescription', 'The state a conditional request is about');\n"
                . "joos_result(['ok' => true]);",
            );
        }
    }

    /**
     * One dispatch of a capability that declares ConditionalWrite, inside the site, over
     * the real settings reader and writer, with the option read back afterwards.
     *
     * @return array{code: string|null, status: int|null, stored: string|null}
     */
    private function guardedWrite(string $value, ?string $ifMatch): array
    {
        $answer = Site::evaluate(
            '$value = ' . var_export($value, true) . ';$ifMatch = ' . var_export($ifMatch, true) . ";\n"
            . <<<'PHP'
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';

            $reader = new \JOOservices\Core\Adapter\WordPress\Settings\WordPressSettingsReader();
            $writer = new \JOOservices\Core\Adapter\WordPress\Settings\WordPressSettingsWriter();
            $redactor = new \JOOservices\Core\Audit\Redactor();
            $exposed = new \JOOservices\Core\Settings\ExposedSettings(['blogdescription']);
            $contract = new \JOOservices\Core\Capability\Contract\CapabilityContract(
                \JOOservices\Core\Capability\Contract\CapabilityKey::fromString('settings.guarded@v1'),
                new \JOOservices\Core\Capability\Contract\CapabilityHandlerReference('joos.guarded.handler'),
                new \JOOservices\Core\Capability\Contract\SchemaReference('schemas/settings/set-input.json'),
                new \JOOservices\Core\Capability\Contract\SchemaReference('schemas/settings/set-output.json'),
                new \JOOservices\Core\Capability\Contract\PolicyRequirement('manage_options'),
                \JOOservices\Core\Capability\Contract\SideEffectClass::LOCAL_WRITE,
                \JOOservices\Core\Capability\Contract\TransactionMode::NONE,
                \JOOservices\Core\Capability\Contract\IdempotencyRule::IDEMPOTENT,
                new \JOOservices\Core\Capability\Contract\ExposureFlags(
                    true,
                    new \JOOservices\Core\Capability\Contract\AbilityExposure(false, false),
                    false,
                ),
                new \JOOservices\Core\Capability\Contract\FieldPolicy(),
                null,
                new \JOOservices\Core\Capability\Etag\ConditionalWrite(),
            );
            $conditional = new \JOOservices\Core\Capability\Etag\ConditionalExecution(
                new class ($exposed, $writer, $redactor) implements
                    \JOOservices\Core\Capability\Pipeline\ExecutionStage
                {
                    public function __construct(
                        private $exposed,
                        private $writer,
                        private $redactor,
                    ) {
                    }

                    public function process(
                        \JOOservices\Core\Capability\Pipeline\PipelineContext $context
                    ): ?\JOOservices\Core\Capability\Pipeline\PipelineResponse {
                        $handler = new \JOOservices\Core\Settings\SettingsSetHandler(
                            $this->exposed,
                            $this->writer,
                            $this->redactor,
                        );

                        return \JOOservices\Core\Capability\Pipeline\PipelineResponse::success(
                            $handler->handle($context->input),
                        );
                    }
                },
                new \JOOservices\Core\Settings\SettingsConditionalStateReader($reader, $redactor),
            );

            $code = null;
            try {
                $response = $conditional->process(new \JOOservices\Core\Capability\Pipeline\PipelineContext(
                    $contract,
                    ['key' => 'blogdescription', 'value' => $value],
                    'joos140-guarded',
                    $ifMatch,
                ));
                $code = $response->problemCode;
            } catch (\JOOservices\Core\Error\ProblemException $failure) {
                $code = $failure->problemCode();
            }

            joos_result([
                'code' => $code,
                'status' => $code === null
                    ? null
                    : (new \JOOservices\Core\Error\ProblemException($code))->status(),
                'stored' => get_option('blogdescription'),
            ]);
            PHP,
        );

        $code = $answer['code'] ?? null;
        $status = $answer['status'] ?? null;
        $stored = $answer['stored'] ?? null;

        return [
            'code' => is_string($code) ? $code : null,
            'status' => is_int($status) ? $status : null,
            'stored' => is_string($stored) ? $stored : null,
        ];
    }

    /**
     * One GET as the administrator, with the raw body kept so a 304 can be shown to carry none.
     *
     * @param list<string> $extraHeaders
     * @return array{status: int, headers: array<string, string>, body: array<mixed>, raw: string}
     */
    private function get(string $path, array $extraHeaders = []): array
    {
        $headers = array_merge([
            'Accept: application/json, application/problem+json',
            'Authorization: Basic ' . base64_encode(
                self::$administrator['login'] . ':' . self::$administrator['password'],
            ),
        ], $extraHeaders);
        $stream = fopen(self::$baseUrl . $path, 'r', false, stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
        ]]));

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
