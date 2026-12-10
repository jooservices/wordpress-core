<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-197 on a disposable WordPress: capability.list@v1 answers the registry of the
 * running site.
 *
 * The point of the suite is that the answer is the registry and not a copy of it. The
 * set of keys is compared with the operations in the generated contract, and one entry's
 * schemas are compared with the files on disk, so a capability that is registered
 * without being described, or described without being registered, fails here.
 */
final class CapabilityListTest extends TestCase
{
    private const ROUTE = '/wp-json/joos/v1/capabilities/capability/list/v1';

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
        /** @var array{administrator: array{id: int, login: string, password: string}, subscriber: array{id: int, login: string, password: string}} $users */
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
            $users = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos197-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos197']);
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

    public function testAC1AndAC4ItWalksEveryPageAndAnswersExactlyTheRegisteredRestCapabilities(): void
    {
        $seen = [];
        $cursor = null;
        $pages = 0;
        $described = [];

        do {
            $query = 'pageSize=5';

            if (is_string($cursor)) {
                $query .= '&cursor=' . rawurlencode($cursor);
            }

            $answer = $this->get(self::ROUTE . '?' . $query, self::$administrator);
            self::assertSame(200, $answer['status'], (string) json_encode($answer['body']));
            $data = $answer['body']['data'] ?? null;
            self::assertIsArray($data);
            $items = $data['items'] ?? null;
            self::assertIsArray($items);
            self::assertLessThanOrEqual(5, count($items));

            foreach ($items as $item) {
                self::assertIsArray($item);
                $key = $item['key'] ?? null;
                self::assertIsString($key);
                $seen[] = $key;
                $described[$key] = $item;
            }

            self::assertArrayHasKey('next', $data);
            $cursor = $data['next'];
            self::assertTrue($cursor === null || is_string($cursor));
            ++$pages;
        } while (is_string($cursor) && $pages < count($this->operationKeys()) + 2);

        self::assertNull($cursor, 'The walk did not finish.');
        self::assertGreaterThan(1, $pages, 'The capability answered everything in one page.');
        self::assertSame(count($seen), count(array_unique($seen)));

        // The registry of the running site, compared with the contract generated from
        // it: a capability registered without an operation, or an operation whose
        // capability is not registered, shows up as a difference here.
        $expected = $this->operationKeys();
        $answered = $seen;
        sort($expected);
        sort($answered);
        self::assertSame($expected, $answered);

        $entry = $described['capability.list@v1'] ?? null;
        self::assertIsArray($entry);
        self::assertSame(1, $entry['version'] ?? null);
        self::assertSame('manage_options', $entry['policy'] ?? null);
        self::assertSame('pure', $entry['side_effect'] ?? null);
        self::assertSame(
            ['rest' => true, 'abilities' => ['enabled' => true, 'show_in_rest' => true], 'wp_cli' => true],
            $entry['exposure'] ?? null,
        );
        self::assertTrue($entry['paginated'] ?? null);
        self::assertFalse($entry['conditional_write'] ?? null);
        self::assertFalse($entry['rate_limited'] ?? null);

        // A write of another area, so the flags are read on a contract that sets them.
        $conditional = $described['settings.set@v1'] ?? null;
        self::assertIsArray($conditional);
        self::assertSame('local_write', $conditional['side_effect'] ?? null);
        self::assertFalse($conditional['paginated'] ?? null);
    }

    public function testAC2EachEntryCarriesTheSchemaDocumentsTheSiteValidatesAgainst(): void
    {
        $answer = $this->get(self::ROUTE . '?pageSize=50', self::$administrator);
        self::assertSame(200, $answer['status'], (string) json_encode($answer['body']));
        $data = $answer['body']['data'] ?? null;
        self::assertIsArray($data);
        $items = $data['items'] ?? null;
        self::assertIsArray($items);
        $checked = 0;

        foreach ($items as $item) {
            self::assertIsArray($item);
            $key = $item['key'] ?? null;
            self::assertIsString($key);

            // Each document names itself, so it is compared with the file it claims to
            // be rather than with a file name guessed from the capability key.
            foreach (['input_schema', 'output_schema'] as $member) {
                $document = $item[$member] ?? null;
                self::assertIsArray($document, $key . ' answered no ' . $member . '.');
                self::assertSame(
                    $this->schemaOnDisk($this->fileNameOf($document, $key)),
                    $document,
                    'The ' . $member . ' of ' . $key . ' is not the document on disk.',
                );
                ++$checked;
            }
        }

        self::assertGreaterThan(40, $checked, 'The page under test held almost nothing.');
    }

    public function testAC3ACallerWhoMayNotAdministerTheSiteIsRefused(): void
    {
        $refused = $this->get(self::ROUTE, self::$subscriber);

        self::assertSame(403, $refused['status'], (string) json_encode($refused['body']));
        self::assertSame('joos.forbidden', $refused['body']['code'] ?? null);
    }

    public function testAC3TheCapabilityIsRegisteredAsAnAbilityTooAndNotOnlyOverRest(): void
    {
        // The abilities adapter registers every contract whose exposure enables it, and
        // the parity gate reads this list. A key missing from it is a capability the
        // gate would let through as REST-only.
        /** @var list<string> $abilities */
        $abilities = require dirname(__DIR__, 2) . '/contracts/registered-abilities.php';

        self::assertContains('capability.list@v1', $abilities);
    }

    /**
     * The versioned keys of the REST operations in the generated contract.
     *
     * The key is read back from the path, which the contract and the REST adapter both
     * build from one rule: the segments after the capabilities prefix are the name and
     * the last one is the version.
     *
     * @return list<string>
     */
    private function operationKeys(): array
    {
        $contents = file_get_contents(dirname(__DIR__, 2) . '/contracts/openapi.json');
        self::assertIsString($contents);
        $document = json_decode($contents, true);
        self::assertIsArray($document);
        $paths = $document['paths'] ?? null;
        self::assertIsArray($paths);
        $keys = [];

        foreach (array_keys($paths) as $path) {
            self::assertIsString($path);
            $prefix = '/joos/v1/capabilities/';
            self::assertStringStartsWith($prefix, $path);
            // explode never returns an empty list, so the last segment is always there.
            $segments = explode('/', substr($path, strlen($prefix)));
            $version = array_pop($segments);
            self::assertStringStartsWith('v', $version);
            $keys[] = implode('.', $segments) . '@' . $version;
        }

        return $keys;
    }

    /**
     * The file a schema document says it is, relative to the schema directory.
     */
    private function fileNameOf(mixed $document, string $key): string
    {
        self::assertIsArray($document);
        $id = $document['$id'] ?? null;
        self::assertIsString($id, 'A schema of ' . $key . ' does not name itself.');
        $marker = '/core/schemas/';
        $at = strpos($id, $marker);
        self::assertIsInt($at, 'The schema identifier ' . $id . ' is not one of Core\'s own.');

        return substr($id, $at + strlen('/core/'));
    }

    private function schemaOnDisk(string $relative): mixed
    {
        $path = dirname(__DIR__, 2) . '/' . $relative;
        $contents = file_get_contents($path);
        self::assertIsString($contents, 'The schema file ' . $relative . ' could not be read.');

        return json_decode($contents, true);
    }

    /**
     * @param array{id: int, login: string, password: string} $as
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function get(string $path, array $as): array
    {
        $headers = [
            'Accept: application/json, application/problem+json',
            'Authorization: Basic ' . base64_encode($as['login'] . ':' . $as['password']),
        ];
        $stream = fopen(self::$baseUrl . $path, 'r', false, stream_context_create(['http' => [
            'method' => 'GET',
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
            'header' => implode("\r\n", $headers),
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
