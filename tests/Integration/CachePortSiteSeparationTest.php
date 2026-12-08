<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The cache port on a real multisite: the object cache is one shared instance,
 * and the group is global, so only the site the adapter resolves into the key
 * keeps a value written on one site away from another.
 */
final class CachePortSiteSeparationTest extends TestCase
{
    private const PLUGIN_DIR = '/var/www/html/wp-content/plugins/jooservices-core';

    private static string $envFile = '';

    private static string $project = '';

    private static string $containerId = '';

    private static string $host = '';

    /** @var array<string, mixed> */
    private static array $seen = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        try {
            self::startSite();
            self::convertToMultisite();
            self::writeMultisiteConstants();
            $secondId = self::createSecondSite();
            self::installPlugin();
            self::$seen = self::evaluate($secondId);
        } catch (\Throwable $error) {
            self::stopSite();
            throw $error;
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::stopSite();
        parent::tearDownAfterClass();
    }

    public function testTheSiteIsAMultisiteWithTheMainSiteCurrent(): void
    {
        self::assertTrue(self::$seen['multisite']);
        self::assertSame(1, self::$seen['mainBlogId']);
    }

    public function testAValueWrittenOnOneSiteIsNotReadableFromAnother(): void
    {
        self::assertSame('main-site-value', self::$seen['onMain']);
        self::assertSame(2, self::$seen['switchedBlogId']);
        self::assertNull(self::$seen['onSecond']);
    }

    public function testEachSiteKeepsItsOwnValueAfterSwitchingBack(): void
    {
        self::assertSame('second-site-value', self::$seen['secondWrote']);
        self::assertSame(1, self::$seen['restoredBlogId']);
        self::assertSame('main-site-value', self::$seen['mainStill']);
    }

    private static function startSite(): void
    {
        self::$envFile = sys_get_temp_dir() . '/joos-cache-ms-' . getmypid() . '.env.test';
        self::$project = 'joos-core-' . substr(strtolower((string) basename(dirname(__DIR__, 2))), 0, 20) . '-ms';

        $result = self::process(
            [
                'env',
                'WP_TEST_ENV_FILE=' . self::$envFile,
                'WP_TEST_PROJECT=' . self::$project,
                'WP_TEST_PORT=auto',
                'bash',
                self::root() . '/tools/test-wordpress',
                'up',
            ],
        );

        if ($result['exitCode'] !== 0) {
            $output = $result['stderr'] . $result['stdout'];
            throw new RuntimeException("Starting the multisite fixture failed.\n{$output}");
        }

        $ps = self::compose(['ps', '-q', 'wordpress']);
        $id = trim(strtok($ps['stdout'], "\n") ?: '');

        if ($ps['exitCode'] !== 0 || preg_match('/^[a-f0-9]+$/', $id) !== 1) {
            throw new RuntimeException('The multisite fixture has no running WordPress container.');
        }

        self::$containerId = $id;
        self::$host = '127.0.0.1:' . self::envValue('WP_TEST_PORT');
    }

    private static function convertToMultisite(): void
    {
        $result = self::compose(
            [
                'run', '--rm', '-T', 'wpcli', 'wp', '--no-color',
                'core', 'multisite-convert', '--title=Core MS Test', '--skip-config',
            ],
        );

        if ($result['exitCode'] !== 0) {
            $output = $result['stderr'] . $result['stdout'];
            throw new RuntimeException("Converting the fixture to multisite failed.\n{$output}");
        }
    }

    private static function writeMultisiteConstants(): void
    {
        $constants = "define( 'WP_ALLOW_MULTISITE', true );\n"
            . "define( 'MULTISITE', true );\n"
            . "define( 'SUBDOMAIN_INSTALL', false );\n"
            . "\$base = '/';\n"
            . "define( 'DOMAIN_CURRENT_SITE', '" . self::$host . "' );\n"
            . "define( 'PATH_CURRENT_SITE', '/' );\n"
            . "define( 'SITE_ID_CURRENT_SITE', 1 );\n"
            . "define( 'BLOG_ID_CURRENT_SITE', 1 );\n";

        $script = "\$path = '/var/www/html/wp-config.php';\n"
            . "\$content = (string) file_get_contents(\$path);\n"
            . "\$token = \"/* That's all, stop editing!\";\n"
            . "if (strpos(\$content, \"define( 'MULTISITE'\" ) !== false) {\n"
            . "    exit(0);\n"
            . "}\n"
            . "\$content = str_replace(\$token, " . var_export($constants, true) . " . \$token, \$content);\n"
            . "file_put_contents(\$path, \$content);\n";

        $result = self::process(['docker', 'exec', self::$containerId, 'php', '-r', $script]);

        if ($result['exitCode'] !== 0) {
            $output = $result['stderr'] . $result['stdout'];
            throw new RuntimeException("Writing the multisite constants failed.\n{$output}");
        }
    }

    private static function createSecondSite(): int
    {
        $result = self::compose(
            [
                'run', '--rm', '-T', 'wpcli', 'wp', '--no-color',
                '--url=http://' . self::$host . '/', 'site', 'create', '--slug=second', '--title=Second', '--porcelain',
            ],
        );

        if ($result['exitCode'] !== 0) {
            $output = $result['stderr'] . $result['stdout'];
            throw new RuntimeException("Creating the second site failed.\n{$output}");
        }

        $id = (int) trim($result['stdout']);

        if ($id < 2) {
            throw new RuntimeException('The second site was not created with a blog id of its own.');
        }

        return $id;
    }

    private static function installPlugin(): void
    {
        $root = self::root();

        self::must([
            ['docker', 'exec', self::$containerId, 'rm', '-rf', self::PLUGIN_DIR],
            ['docker', 'exec', self::$containerId, 'mkdir', '-p', self::PLUGIN_DIR],
            ['docker', 'cp', $root . '/src', self::$containerId . ':' . self::PLUGIN_DIR . '/src'],
            ['docker', 'cp', $root . '/vendor', self::$containerId . ':' . self::PLUGIN_DIR . '/vendor'],
            ['docker', 'exec', self::$containerId, 'chmod', '-R', 'a+rX', self::PLUGIN_DIR],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function evaluate(int $secondId): array
    {
        $host = var_export(self::$host, true);
        $second = var_export($secondId, true);
        $script = "<?php\n"
            . "declare(strict_types=1);\n"
            . "\$_SERVER['HTTP_HOST'] = {$host};\n"
            . "\$_SERVER['REQUEST_URI'] = '/';\n"
            . "require '/var/www/html/wp-load.php';\n"
            . "function joos_result(array \$value): void\n"
            . "{\n    echo \"\\nJOOS_RESULT:\", json_encode(\$value), \"\\n\";\n}\n"
            . "require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';\n"
            . "\$cache = new \\JOOservices\\Core\\Adapter\\WordPress\\Persistence\\WordPressCachePort();\n"
            . "\$seen = [];\n"
            . "\$seen['multisite'] = is_multisite();\n"
            . "\$seen['mainBlogId'] = get_current_blog_id();\n"
            . "\$cache->set('joos_cache_ms', 'k', 'main-site-value');\n"
            . "\$seen['onMain'] = \$cache->get('joos_cache_ms', 'k');\n"
            . "switch_to_blog({$second});\n"
            . "\$seen['switchedBlogId'] = get_current_blog_id();\n"
            . "\$seen['onSecond'] = \$cache->get('joos_cache_ms', 'k');\n"
            . "\$cache->set('joos_cache_ms', 'k', 'second-site-value');\n"
            . "\$seen['secondWrote'] = \$cache->get('joos_cache_ms', 'k');\n"
            . "restore_current_blog();\n"
            . "\$seen['restoredBlogId'] = get_current_blog_id();\n"
            . "\$seen['mainStill'] = \$cache->get('joos_cache_ms', 'k');\n"
            . "joos_result(\$seen);\n";

        $result = self::process(
            ['docker', 'exec', '-i', self::$containerId, 'php', '-d', 'display_errors=1'],
            $script,
        );
        $position = strrpos($result['stdout'], "\nJOOS_RESULT:");

        if ($result['exitCode'] !== 0 || $position === false) {
            throw new RuntimeException(
                "The multisite script failed (exit {$result['exitCode']})\n{$result['stderr']}{$result['stdout']}",
            );
        }

        $decoded = json_decode(trim(substr($result['stdout'], $position + strlen("\nJOOS_RESULT:"))), true);

        if (!is_array($decoded)) {
            throw new RuntimeException('The multisite script returned something that is not a JSON object.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private static function stopSite(): void
    {
        if (self::$envFile !== '') {
            self::process(
                [
                    'env',
                    'WP_TEST_ENV_FILE=' . self::$envFile,
                    'bash',
                    self::root() . '/tools/test-wordpress',
                    'down',
                ],
            );
            self::$envFile = '';
        }
    }

    /**
     * @param list<list<string>> $commands
     */
    private static function must(array $commands): void
    {
        foreach ($commands as $command) {
            $result = self::process($command);

            if ($result['exitCode'] !== 0) {
                throw new RuntimeException(
                    "Command failed (exit {$result['exitCode']}): " . implode(' ', $command) . "\n{$result['stderr']}",
                );
            }
        }
    }

    /**
     * @param list<string> $arguments
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private static function compose(array $arguments, string $input = ''): array
    {
        $command = array_merge(
            [
                'docker', 'compose', '--project-name', self::$project, '--env-file', self::$envFile,
                '-f', self::root() . '/compose.test.yaml',
            ],
            $arguments,
        );

        return self::process($command, $input);
    }

    /**
     * @param list<string> $command
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private static function process(array $command, string $input = ''): array
    {
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Could not start a process.');
        }

        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [
            'exitCode' => proc_close($process),
            'stdout' => is_string($stdout) ? $stdout : '',
            'stderr' => is_string($stderr) ? $stderr : '',
        ];
    }

    private static function envValue(string $name): string
    {
        $lines = file(self::$envFile, FILE_IGNORE_NEW_LINES);

        foreach ($lines === false ? [] : $lines as $line) {
            if (str_starts_with($line, $name . '=')) {
                return trim(substr($line, strlen($name) + 1), "\"'");
            }
        }

        throw new RuntimeException($name . ' is missing from the multisite fixture environment file.');
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
