<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Smoke;

use RuntimeException;

/**
 * Talks to the disposable WordPress started by tools/test-wordpress.
 *
 * The site's own PHP is what runs the plugin. Passwords stay in the ignored
 * environment file; this class reads only the project name and the loopback port.
 */
final class DisposableSite
{
    private const PLUGIN = 'jooservices-core/jooservices-core.php';

    private const PLUGIN_DIR = '/var/www/html/wp-content/plugins/jooservices-core';

    private const PROBE = '/tmp/joos-bootstrap-probe';

    private const MU_PLUGIN = '/var/www/html/wp-content/mu-plugins/joos-bootstrap-probe.php';

    private static string $envFile = '';

    private static string $project = '';

    private static string $port = '';

    private static string $containerId = '';

    public static function requireRunning(): void
    {
        $envFile = getenv('WP_TEST_ENV_FILE');
        self::$envFile = is_string($envFile) && $envFile !== '' ? $envFile : self::root() . '/.env.test';

        if (!is_file(self::$envFile)) {
            throw new RuntimeException(
                'Smoke tests need a disposable site. Run tools/test-wordpress up first.',
            );
        }

        self::$project = self::envValue('WP_TEST_PROJECT');
        self::$port = self::envValue('WP_TEST_PORT');

        if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', self::$project) !== 1) {
            throw new RuntimeException('WP_TEST_PROJECT in the test environment file is not a compose project name.');
        }

        if (preg_match('/^[0-9]+$/', self::$port) !== 1) {
            throw new RuntimeException('WP_TEST_PORT in the test environment file is not a port number.');
        }

        $ps = self::run(array_merge(self::compose(), ['ps', '-q', 'wordpress']));

        if ($ps['exitCode'] !== 0) {
            throw new RuntimeException('Could not inspect the disposable site: ' . $ps['stderr']);
        }

        $id = '';

        foreach (explode("\n", $ps['stdout']) as $line) {
            $line = trim($line);

            if ($line !== '') {
                $id = $line;
                break;
            }
        }

        if (preg_match('/^[a-f0-9]+$/', $id) !== 1) {
            throw new RuntimeException(
                'The disposable WordPress container is not running. Run tools/test-wordpress up first.',
            );
        }

        self::$containerId = $id;
    }

    public static function installPlugin(): void
    {
        $root = self::root();
        $id = self::$containerId;
        $dest = self::PLUGIN_DIR;

        self::must([
            ['docker', 'exec', $id, 'rm', '-rf', $dest],
            ['docker', 'exec', $id, 'mkdir', '-p', $dest],
            ['docker', 'cp', $root . '/jooservices-core.php', $id . ':' . $dest . '/jooservices-core.php'],
            ['docker', 'cp', $root . '/src', $id . ':' . $dest . '/src'],
            ['docker', 'cp', $root . '/schemas', $id . ':' . $dest . '/schemas'],
            // Composer autoload files require the installed packages as soon as the autoload loads.
            ['docker', 'cp', $root . '/vendor', $id . ':' . $dest . '/vendor'],
            ['docker', 'exec', $id, 'chmod', '-R', 'a+rX', $dest],
        ]);
    }

    public static function activatePlugin(): void
    {
        $result = self::php(
            "<?php\n"
            . "declare(strict_types=1);\n"
            . "require '/var/www/html/wp-load.php';\n"
            . "require_once ABSPATH . 'wp-admin/includes/plugin.php';\n"
            . '$plugin = ' . var_export(self::PLUGIN, true) . ";\n"
            . "if (!is_plugin_active(\$plugin)) {\n"
            . "    \$activated = activate_plugin(\$plugin);\n"
            . "    if (is_wp_error(\$activated)) {\n"
            . "        fwrite(STDERR, \$activated->get_error_message() . PHP_EOL);\n"
            . "        exit(1);\n"
            . "    }\n"
            . "}\n"
            . "echo is_plugin_active(\$plugin) ? \"plugin=active\\n\" : \"plugin=inactive\\n\";\n",
        );

        if ($result['exitCode'] !== 0 || !str_contains($result['stdout'], "plugin=active\n")) {
            throw new RuntimeException(self::failure('Activating the plugin failed', $result));
        }
    }

    public static function pluginIsActive(): bool
    {
        $result = self::php(
            "<?php\n"
            . "declare(strict_types=1);\n"
            . "require '/var/www/html/wp-load.php';\n"
            . "require_once ABSPATH . 'wp-admin/includes/plugin.php';\n"
            . 'echo is_plugin_active(' . var_export(self::PLUGIN, true) . ')'
            . " ? \"plugin=active\\n\" : \"plugin=inactive\\n\";\n",
        );

        return $result['exitCode'] === 0 && str_contains($result['stdout'], "plugin=active\n");
    }

    /**
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    public static function directAccess(): array
    {
        return self::run([
            PHP_BINARY,
            '-d',
            'display_errors=1',
            self::root() . '/jooservices-core.php',
        ]);
    }

    /**
     * A fresh PHP process inside the site, so plugins_loaded fires again.
     */
    public static function kernelBootedInFreshLoad(): string
    {
        return self::php(
            "<?php\n"
            . "declare(strict_types=1);\n"
            . "require '/var/www/html/wp-load.php';\n"
            . "echo \\JOOservices\\Core\\Kernel\\Kernel::booted() ? \"kernel=booted\\n\" : \"kernel=not-booted\\n\";\n",
        )['stdout'];
    }

    public static function installWebProbe(): void
    {
        $source = sys_get_temp_dir() . '/joos-bootstrap-probe.php';
        $written = file_put_contents(
            $source,
            "<?php\n"
            . "declare(strict_types=1);\n"
            . "add_action('plugins_loaded', static function (): void {\n"
            . "    \$booted = \\JOOservices\\Core\\Kernel\\Kernel::booted();\n"
            . '    file_put_contents(' . var_export(self::PROBE, true)
            . ", \$booted ? 'kernel=booted' : 'kernel=not-booted');\n"
            . "}, 1);\n",
        );

        if ($written === false) {
            throw new RuntimeException('Could not write the web probe.');
        }

        try {
            self::must([
                ['docker', 'exec', self::$containerId, 'mkdir', '-p', '/var/www/html/wp-content/mu-plugins'],
                ['docker', 'cp', $source, self::$containerId . ':' . self::MU_PLUGIN],
                ['docker', 'exec', self::$containerId, 'chmod', 'a+r', self::MU_PLUGIN],
            ]);
        } finally {
            unlink($source);
        }
    }

    public static function removeWebProbe(): void
    {
        if (self::$containerId === '') {
            return;
        }

        self::run(['docker', 'exec', self::$containerId, 'rm', '-f', self::MU_PLUGIN, self::PROBE]);
    }

    /**
     * @return array{status: int, body: string, probe: string}
     */
    public static function webRequest(): array
    {
        self::run(['docker', 'exec', self::$containerId, 'rm', '-f', self::PROBE]);

        $bodyFile = tempnam(sys_get_temp_dir(), 'joos-smoke-body-');

        if ($bodyFile === false) {
            throw new RuntimeException('Could not create a temporary file for the site response.');
        }

        $curl = self::run([
            'curl',
            '--silent',
            '--show-error',
            '--location',
            '--max-time',
            '10',
            '--output',
            $bodyFile,
            '--write-out',
            '%{http_code}',
            'http://127.0.0.1:' . self::$port . '/',
        ]);

        if ($curl['exitCode'] !== 0) {
            unlink($bodyFile);

            throw new RuntimeException(self::failure('The site did not answer', $curl));
        }

        $body = file_get_contents($bodyFile);
        unlink($bodyFile);

        $probe = self::run(['docker', 'exec', self::$containerId, 'cat', self::PROBE]);

        return [
            'status' => (int) trim($curl['stdout']),
            'body' => is_string($body) ? $body : '',
            'probe' => trim($probe['stdout']),
        ];
    }

    /**
     * Includes the bootstrap on the site's PHP with a chosen $wp_version and
     * without loading WordPress, so a missed guard calls add_action and fatals.
     *
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    public static function includeBootstrapAtWordPressVersion(?string $version): array
    {
        if ($version === null) {
            $assignment = '$wp_version = null;';
        } elseif (preg_match('/^\d+\.\d+\.\d+$/', $version) === 1) {
            $assignment = "\$wp_version = '" . $version . "';";
        } else {
            throw new RuntimeException('The WordPress version fixture is not a dotted version.');
        }

        return self::php(
            "<?php\n"
            . "declare(strict_types=1);\n"
            . "define('ABSPATH', '/var/www/html/');\n"
            . $assignment . "\n"
            . "require '" . self::PLUGIN_DIR . "/jooservices-core.php';\n"
            . "echo \"no-fatal\\n\";\n",
        );
    }

    /**
     * The same file, on PHP 8.2, which is below the supported floor.
     * No ports are published and the container has no network.
     *
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    public static function includeBootstrapOnPhp82(): array
    {
        $directory = sys_get_temp_dir() . '/joos-smoke-' . bin2hex(random_bytes(4));

        if (!mkdir($directory, 0700) && !is_dir($directory)) {
            throw new RuntimeException('Could not create a temporary directory.');
        }

        $probe = $directory . '/probe.php';
        file_put_contents(
            $probe,
            "<?php\n"
            . "declare(strict_types=1);\n"
            . "define('ABSPATH', '/tmp/');\n"
            . "\$wp_version = '7.1.5';\n"
            . "require '/plugin/jooservices-core.php';\n"
            . "echo \"no-fatal\\n\";\n",
        );

        try {
            return self::run([
                'docker',
                'run',
                '--rm',
                '--network',
                'none',
                '-v',
                self::root() . '/jooservices-core.php:/plugin/jooservices-core.php:ro',
                '-v',
                $probe . ':/probe.php:ro',
                '--entrypoint',
                'php',
                'php:8.2-cli',
                '-d',
                'display_errors=1',
                '/probe.php',
            ]);
        } finally {
            unlink($probe);
            rmdir($directory);
        }
    }

    public static function wordpressVersion(): string
    {
        $result = self::php(
            "<?php\n"
            . "declare(strict_types=1);\n"
            . "require '/var/www/html/wp-includes/version.php';\n"
            . "echo \$wp_version, \"\\n\";\n",
        );

        return trim($result['stdout']);
    }

    public static function phpVersion(): string
    {
        $result = self::run([
            'docker',
            'exec',
            self::$containerId,
            'php',
            '-r',
            'echo PHP_VERSION;',
        ]);

        return trim($result['stdout']);
    }

    /**
     * @param list<list<string>> $commands
     */
    private static function must(array $commands): void
    {
        foreach ($commands as $command) {
            $result = self::run($command);

            if ($result['exitCode'] !== 0) {
                throw new RuntimeException(self::failure('Command failed', $result));
            }
        }
    }

    /**
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private static function php(string $source): array
    {
        $directory = sys_get_temp_dir() . '/joos-smoke-' . bin2hex(random_bytes(4));

        if (!mkdir($directory, 0700) && !is_dir($directory)) {
            throw new RuntimeException('Could not create a temporary directory.');
        }

        $script = $directory . '/script.php';
        file_put_contents($script, $source);

        try {
            self::must([
                ['docker', 'cp', $script, self::$containerId . ':/tmp/joos-smoke-script.php'],
            ]);

            return self::run([
                'docker',
                'exec',
                self::$containerId,
                'php',
                '-d',
                'display_errors=1',
                '/tmp/joos-smoke-script.php',
            ]);
        } finally {
            self::run(['docker', 'exec', self::$containerId, 'rm', '-f', '/tmp/joos-smoke-script.php']);
            unlink($script);
            rmdir($directory);
        }
    }

    /**
     * @return list<string>
     */
    private static function compose(): array
    {
        return [
            'docker',
            'compose',
            '--project-name',
            self::$project,
            '--env-file',
            self::$envFile,
            '-f',
            self::root() . '/compose.test.yaml',
        ];
    }

    private static function envValue(string $name): string
    {
        $prefix = $name . '=';
        $lines = file(self::$envFile, FILE_IGNORE_NEW_LINES);

        if ($lines === false) {
            throw new RuntimeException('The test environment file is not readable.');
        }

        foreach ($lines as $line) {
            if (!str_starts_with($line, $prefix)) {
                continue;
            }

            return self::unquote(substr($line, strlen($prefix)));
        }

        throw new RuntimeException($name . ' is missing from the test environment file.');
    }

    private static function unquote(string $value): string
    {
        $length = strlen($value);

        if ($length >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[0] === $value[$length - 1]) {
            return substr($value, 1, -1);
        }

        return $value;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * @param list<string> $command
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private static function run(array $command): array
    {
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Could not start a process.');
        }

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

    /**
     * @param array{exitCode: int, stdout: string, stderr: string} $result
     */
    private static function failure(string $message, array $result): string
    {
        return $message . ' (exit ' . $result['exitCode'] . ")\n" . $result['stderr'] . $result['stdout'];
    }
}
