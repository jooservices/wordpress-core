<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use RuntimeException;

/**
 * Runs PHP inside the disposable WordPress that tools/test-wordpress started.
 *
 * Every call is a fresh PHP process in the site's container, so each activation
 * below is a separate request, as it would be on a real site.
 */
final class Site
{
    private const PLUGIN = 'jooservices-core/jooservices-core.php';

    private const PLUGIN_DIR = '/var/www/html/wp-content/plugins/jooservices-core';

    private const MU_PLUGIN = '/var/www/html/wp-content/mu-plugins/joos-activation-probe.php';

    private static string $containerId = '';

    public static function requireRunning(): void
    {
        $fromEnvironment = getenv('WP_TEST_ENV_FILE');
        $envFile = is_string($fromEnvironment) && $fromEnvironment !== ''
            ? $fromEnvironment
            : self::root() . '/.env.test';

        if (!is_file($envFile)) {
            throw new RuntimeException('Integration tests need a disposable site. Run tools/test-wordpress up first.');
        }

        $project = self::envValue($envFile, 'WP_TEST_PROJECT');

        if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $project) !== 1) {
            throw new RuntimeException('WP_TEST_PROJECT in the test environment file is not a compose project name.');
        }

        $ps = self::run(
            [
                'docker', 'compose', '--project-name', $project, '--env-file', $envFile,
                '-f', self::root() . '/compose.test.yaml', 'ps', '-q', 'wordpress',
            ],
            '',
        );
        $id = trim(strtok($ps['stdout'], "\n") ?: '');

        if ($ps['exitCode'] !== 0 || preg_match('/^[a-f0-9]+$/', $id) !== 1) {
            throw new RuntimeException(
                'The disposable WordPress container is not running. Run tools/test-wordpress up first.',
            );
        }

        self::$containerId = $id;
    }

    /**
     * Copy the plugin in and register the activation probe: the bootstrap file
     * does not yet hook activation, so the probe stands in for that one line.
     */
    public static function install(): void
    {
        $root = self::root();
        $id = self::$containerId;
        $probe = tempnam(sys_get_temp_dir(), 'joos-probe-');

        if ($probe === false) {
            throw new RuntimeException('Could not create a temporary file.');
        }

        file_put_contents(
            $probe,
            "<?php\n"
            . "declare(strict_types=1);\n"
            . 'add_action(' . var_export('activate_' . self::PLUGIN, true) . ", static function (): void {\n"
            . '    require_once ' . var_export(self::PLUGIN_DIR . '/vendor/autoload.php', true) . ";\n"
            . "    \\JOOservices\\Core\\Adapter\\WordPress\\Activation::activate();\n"
            . "});\n",
        );

        // The admin application's bundle is a build output, not a source file: it is
        // there when make assets ran, and the page that loads it says so when it is not.
        $bundle = is_dir($root . '/build/assets')
            ? [['docker', 'exec', $id, 'mkdir', '-p', self::PLUGIN_DIR . '/build'],
                ['docker', 'cp', $root . '/build/assets', $id . ':' . self::PLUGIN_DIR . '/build/assets']]
            : [];

        try {
            self::must([
                ['docker', 'exec', $id, 'rm', '-rf', self::PLUGIN_DIR],
                ['docker', 'exec', $id, 'mkdir', '-p', self::PLUGIN_DIR, '/var/www/html/wp-content/mu-plugins'],
                [
                    'docker', 'cp', $root . '/jooservices-core.php',
                    $id . ':' . self::PLUGIN_DIR . '/jooservices-core.php',
                ],
                ['docker', 'cp', $root . '/src', $id . ':' . self::PLUGIN_DIR . '/src'],
                ['docker', 'cp', $root . '/schemas', $id . ':' . self::PLUGIN_DIR . '/schemas'],
                ['docker', 'cp', $root . '/vendor', $id . ':' . self::PLUGIN_DIR . '/vendor'],
                ...$bundle,
                ['docker', 'cp', $probe, $id . ':' . self::MU_PLUGIN],
                ['docker', 'exec', $id, 'chmod', '-R', 'a+rX', self::PLUGIN_DIR, self::MU_PLUGIN],
            ]);
        } finally {
            unlink($probe);
        }
    }

    public static function uninstall(): void
    {
        if (self::$containerId !== '') {
            self::run(['docker', 'exec', self::$containerId, 'rm', '-f', self::MU_PLUGIN], '');
        }
    }

    /**
     * Install the built prefixed tree (build/vendor-prefixed) as the plugin, entry
     * and standalone autoloader included, so the plugin runs without Composer.
     */
    public static function installArtifact(): void
    {
        $root = self::root();
        $id = self::$containerId;

        self::must([
            ['docker', 'exec', $id, 'rm', '-rf', self::PLUGIN_DIR],
            ['docker', 'exec', $id, 'mkdir', '-p', self::PLUGIN_DIR],
            ['docker', 'cp', $root . '/build/vendor-prefixed/.', $id . ':' . self::PLUGIN_DIR . '/'],
            ['docker', 'exec', $id, 'chmod', '-R', 'a+rX', self::PLUGIN_DIR],
        ]);
    }

    public static function activatePlugin(): void
    {
        $result = self::evaluate(
            "if (!is_plugin_active(JOOS_PLUGIN)) {\n"
            . "    \$activated = activate_plugin(JOOS_PLUGIN);\n"
            . "    if (is_wp_error(\$activated)) {\n"
            . "        fwrite(STDERR, \$activated->get_error_message() . PHP_EOL);\n"
            . "        exit(1);\n"
            . "    }\n"
            . "}\n"
            . "joos_result(['active' => is_plugin_active(JOOS_PLUGIN)]);",
        );

        if (($result['active'] ?? false) !== true) {
            throw new RuntimeException('Activating the plugin failed.');
        }
    }

    public static function deactivatePlugin(): void
    {
        self::evaluate("deactivate_plugins(JOOS_PLUGIN); joos_result([]);");
    }

    /**
     * Run a statement block in a fresh PHP process with WordPress loaded and
     * return what it passed to joos_result().
     *
     * @return array<string, mixed>
     */
    public static function evaluate(string $body): array
    {
        $script = "<?php\n"
            . "declare(strict_types=1);\n"
            . "require '/var/www/html/wp-load.php';\n"
            . "require_once ABSPATH . 'wp-admin/includes/plugin.php';\n"
            . "function joos_result(array \$value): void\n"
            . "{\n    echo \"\\nJOOS_RESULT:\", json_encode(\$value), \"\\n\";\n}\n"
            . 'const JOOS_PLUGIN = ' . var_export(self::PLUGIN, true) . ";\n"
            . $body . "\n";

        $result = self::run(['docker', 'exec', '-i', self::$containerId, 'php', '-d', 'display_errors=1'], $script);
        $position = strrpos($result['stdout'], "\nJOOS_RESULT:");

        if ($result['exitCode'] !== 0 || $position === false) {
            throw new RuntimeException(
                "The site script failed (exit {$result['exitCode']})\n{$result['stderr']}{$result['stdout']}",
            );
        }

        $decoded = json_decode(trim(substr($result['stdout'], $position + strlen("\nJOOS_RESULT:"))), true);

        if (!is_array($decoded)) {
            throw new RuntimeException('The site script returned something that is not a JSON object.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function envValue(string $file, string $name): string
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);

        foreach ($lines === false ? [] : $lines as $line) {
            if (str_starts_with($line, $name . '=')) {
                return trim(substr($line, strlen($name) + 1), "\"'");
            }
        }

        throw new RuntimeException($name . ' is missing from the test environment file.');
    }

    /**
     * @param list<list<string>> $commands
     */
    private static function must(array $commands): void
    {
        foreach ($commands as $command) {
            $result = self::run($command, '');

            if ($result['exitCode'] !== 0) {
                throw new RuntimeException(
                    "Command failed (exit {$result['exitCode']}): " . implode(' ', $command) . "\n{$result['stderr']}",
                );
            }
        }
    }

    /**
     * @param list<string> $command
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private static function run(array $command, string $input): array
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
}
