<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel\Compat;

use JOOservices\Core\Kernel\Compat\VersionGuard;
use PHPUnit\Framework\TestCase;

final class BootstrapTest extends TestCase
{
    public function testDirectAccessExitsWithoutAFatal(): void
    {
        $result = $this->runPhp([PHP_BINARY, '-d', 'display_errors=1', $this->pluginFile()]);

        self::assertSame(0, $result['exitCode'], $result['stderr']);
        self::assertStringNotContainsString('Fatal error', $result['stdout']);
        self::assertStringNotContainsString('Fatal error', $result['stderr']);
    }

    public function testUnsupportedWordPressWithoutHookFunctionsDoesNotFatal(): void
    {
        foreach (['6.8.9', null] as $version) {
            $assignment = $version === null ? '$wp_version = null;' : "\$wp_version = '" . $version . "';";
            $result = $this->runSource(
                "define('ABSPATH', '/tmp/');\n"
                . $assignment . "\n"
                . 'require ' . var_export($this->pluginFile(), true) . ";\n"
                . "echo \"no-fatal\\n\";\n",
            );

            self::assertSame(0, $result['exitCode'], $version . "\n" . $result['stderr']);
            self::assertStringContainsString("no-fatal\n", $result['stdout']);
            self::assertStringNotContainsString('Fatal error', $result['stderr']);
            self::assertStringNotContainsString('Fatal error', $result['stdout']);
        }
    }

    public function testUnsupportedWordPressDoesNotBootTheKernelAndNotifiesAnAdministrator(): void
    {
        $result = $this->runSource($this->guardedSource(
            "\$wp_version = '6.8.9';\n",
            <<<'PHP'
            $names = [];
            foreach ($GLOBALS['joos_hooks'] ?? [] as $hook) {
                $names[] = $hook[0];
            }
            $loaded = class_exists(\JOOservices\Core\Kernel\Kernel::class, false) ? 'yes' : 'no';
            $silent = '';
            $html = '';
            foreach ($GLOBALS['joos_hooks'] ?? [] as $hook) {
                if ($hook[0] !== 'admin_notices') {
                    continue;
                }
                $GLOBALS['joos_can'] = false;
                ob_start();
                $hook[1]();
                $silent = ob_get_clean();
                $GLOBALS['joos_can'] = true;
                ob_start();
                $hook[1]();
                $html = ob_get_clean();
            }
            echo json_encode(['hooks' => $names, 'loaded' => $loaded, 'silent' => $silent, 'html' => $html]);
            PHP,
        ));

        $decoded = $this->decode($result);
        self::assertSame(['admin_notices'], $decoded['hooks']);
        self::assertSame('no', $decoded['loaded']);
        self::assertSame('', $decoded['silent']);
        self::assertIsString($decoded['html']);
        self::assertStringContainsString('requires WordPress 6.9 or newer', $decoded['html']);
        self::assertStringContainsString('This site is running WordPress 6.8.9.', $decoded['html']);
        self::assertStringNotContainsString('requires PHP', $decoded['html']);
    }

    public function testAnUnreadableWordPressVersionDoesNotBootTheKernel(): void
    {
        $result = $this->runSource($this->guardedSource(
            "\$wp_version = null;\n",
            <<<'PHP'
            $names = [];
            foreach ($GLOBALS['joos_hooks'] ?? [] as $hook) {
                $names[] = $hook[0];
            }
            $GLOBALS['joos_can'] = true;
            $html = '';
            foreach ($GLOBALS['joos_hooks'] ?? [] as $hook) {
                if ($hook[0] !== 'admin_notices') {
                    continue;
                }
                ob_start();
                $hook[1]();
                $html = ob_get_clean();
            }
            echo json_encode([
                'hooks' => $names,
                'loaded' => class_exists(\JOOservices\Core\Kernel\Kernel::class, false) ? 'yes' : 'no',
                'html' => $html,
            ]);
            PHP,
        ));

        $decoded = $this->decode($result);
        self::assertSame(['admin_notices'], $decoded['hooks']);
        self::assertSame('no', $decoded['loaded']);
        self::assertIsString($decoded['html']);
        self::assertStringContainsString('The running WordPress version could not be read.', $decoded['html']);
    }

    public function testSupportedVersionsBootTheKernelAndDoNotNotify(): void
    {
        foreach (['6.9', '6.9.0', '6.10', '7.1.5'] as $version) {
            $result = $this->runSource($this->guardedSource(
                "\$wp_version = '" . $version . "';\n",
                <<<'PHP'
                $names = [];
                $priority = null;
                foreach ($GLOBALS['joos_hooks'] ?? [] as $hook) {
                    $names[] = $hook[0];
                    if ($hook[0] === 'plugins_loaded') {
                        $priority = $hook[2];
                    }
                }
                $bootedBefore = \JOOservices\Core\Kernel\Kernel::booted() ? 'yes' : 'no';
                foreach ($GLOBALS['joos_hooks'] ?? [] as $hook) {
                    if ($hook[0] === 'plugins_loaded') {
                        $hook[1]();
                    }
                }
                echo json_encode([
                    'hooks' => $names,
                    'priority' => $priority,
                    'bootedBefore' => $bootedBefore,
                    'booted' => \JOOservices\Core\Kernel\Kernel::booted() ? 'yes' : 'no',
                ]);
                PHP,
            ));

            $decoded = $this->decode($result);
            self::assertSame(['plugins_loaded'], $decoded['hooks'], $version);
            self::assertSame(0, $decoded['priority'], $version);
            self::assertSame('no', $decoded['bootedBefore'], $version);
            self::assertSame('yes', $decoded['booted'], $version);
        }
    }

    public function testPhpFloorIsCheckedBeforeTheAutoloader(): void
    {
        $source = file_get_contents($this->pluginFile());

        self::assertIsString($source);

        $autoload = strpos($source, '/vendor/autoload.php');
        $phpCheck = strpos($source, 'PHP_VERSION_ID < ' . VersionGuard::MINIMUM_PHP_ID);

        self::assertNotFalse($autoload);
        self::assertNotFalse($phpCheck);
        self::assertLessThan($autoload, $phpCheck);
        self::assertStringNotContainsString('$wp_version', $source);
        self::assertStringNotContainsString('version_compare', $source);
        self::assertStringContainsString(
            'requires PHP ' . VersionGuard::MINIMUM_PHP . ' or newer.',
            $source,
        );
        self::assertStringContainsString('Requires at least: ' . VersionGuard::MINIMUM_WORDPRESS, $source);
    }

    public function testAMissingAutoloaderRegistersNoBootThatCouldNotLoad(): void
    {
        $directory = $this->copyPluginWithoutVendor();

        try {
            $result = $this->runSource(
                "define('ABSPATH', '/tmp/');\n"
                . "\$wp_version = '7.1.5';\n"
                . $this->hookStubs()
                . 'require ' . var_export($directory . '/jooservices-core.php', true) . ";\n"
                . <<<'PHP'

                // Every registered callback is called: a hook naming a class the absent
                // autoloader cannot load fatals here, which is the failure under test.
                foreach ($GLOBALS['joos_hooks'] ?? [] as $hook) {
                    ($hook[1])();
                }

                echo json_encode(['hooks' => count($GLOBALS['joos_hooks'] ?? [])]);
                PHP,
            );

            self::assertSame(['hooks' => 0], $this->decode($result));
        } finally {
            unlink($directory . '/jooservices-core.php');
            rmdir($directory);
        }
    }

    private function copyPluginWithoutVendor(): string
    {
        $directory = tempnam(sys_get_temp_dir(), 'joos-novendor-');

        if (!is_string($directory)) {
            throw new \RuntimeException('Could not create a temporary file.');
        }

        unlink($directory);

        if (!mkdir($directory, 0700)) {
            throw new \RuntimeException('Could not create a temporary directory.');
        }

        if (!copy($this->pluginFile(), $directory . '/jooservices-core.php')) {
            throw new \RuntimeException('Could not copy the plugin file.');
        }

        return $directory;
    }

    private function pluginFile(): string
    {
        return dirname(__DIR__, 4) . '/jooservices-core.php';
    }

    private function guardedSource(string $versionAssignment, string $after): string
    {
        return "define('ABSPATH', '/tmp/');\n"
            . $versionAssignment
            . $this->hookStubs()
            . 'require ' . var_export($this->pluginFile(), true) . ";\n"
            . $after;
    }

    /**
     * The two WordPress functions the bootstrap may call, recording what it registers.
     */
    private function hookStubs(): string
    {
        return <<<'PHP'
        function add_action(string $hook_name, callable $callback, int $priority = 10, int $args = 1): void
        {
            $GLOBALS['joos_hooks'][] = [$hook_name, $callback, $priority, $args];
        }
        function current_user_can(string $capability, mixed ...$args): bool
        {
            return ($GLOBALS['joos_can'] ?? false) === true && $capability === 'manage_options';
        }
        PHP . "\n";
    }

    /**
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runSource(string $body): array
    {
        $path = tempnam(sys_get_temp_dir(), 'joos-boot-');

        if (!is_string($path)) {
            throw new \RuntimeException('Could not create a temporary file.');
        }

        file_put_contents($path, "<?php\n\ndeclare(strict_types=1);\n\n" . $body);

        try {
            return $this->runPhp([PHP_BINARY, '-d', 'display_errors=1', $path]);
        } finally {
            unlink($path);
        }
    }

    /**
     * @param list<string> $command
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runPhp(array $command): array
    {
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new \RuntimeException('Could not start PHP.');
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
     * @return array<mixed>
     */
    private function decode(array $result): array
    {
        self::assertSame(0, $result['exitCode'], $result['stderr'] . $result['stdout']);
        self::assertStringNotContainsString('Fatal error', $result['stderr']);

        $decoded = json_decode($result['stdout'], true);

        if (!is_array($decoded)) {
            throw new \RuntimeException('The bootstrap probe did not return JSON.');
        }

        return $decoded;
    }
}
