<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tools;

use PHPUnit\Framework\TestCase;

final class VendorPrefixEntryTest extends TestCase
{
    private const TOOL = __DIR__ . '/../../../tools/vendor-prefix-entry';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/joos-vendor-prefix-entry-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        self::remove($this->dir);
    }

    public function testRewritesTheAutoloaderLineAndChangesNothingElse(): void
    {
        $source = $this->dir . '/jooservices-core.php';
        $dest = $this->dir . '/build/jooservices-core.php';
        file_put_contents($source, $this->entry('$autoload = __DIR__ . \'/vendor/autoload.php\';'));

        [$status, $output] = $this->runTool($source, $dest);

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('entry_written', $output);

        $written = (string) file_get_contents($dest);
        self::assertStringContainsString('$autoload = __DIR__ . \'/autoload.php\';', $written);
        self::assertStringNotContainsString('/vendor/autoload.php', $written);
        self::assertStringContainsString('Plugin Name: JOOservices WordPress Core', $written);
        self::assertStringContainsString('Version: 0.1.0', $written);
        self::assertStringContainsString('Text Domain: jooservices-core', $written);
    }

    public function testFailsWhenTheAutoloaderLineIsNotTheExpectedOne(): void
    {
        $source = $this->dir . '/jooservices-core.php';
        file_put_contents($source, $this->entry('$autoload = __DIR__ . \'/elsewhere/autoload.php\';'));

        [$status, $output] = $this->runTool($source, $this->dir . '/jooservices-core.php');

        self::assertNotSame(0, $status);
        self::assertStringContainsString('not found exactly once', $output);
    }

    public function testFailsWhenTheSourceIsMissing(): void
    {
        [$status, $output] = $this->runTool($this->dir . '/missing.php', $this->dir . '/out.php');

        self::assertNotSame(0, $status);
        self::assertStringContainsString('could not read', $output);
    }

    private function entry(string $autoloadLine): string
    {
        return <<<'PHP'
<?php

/**
 * Plugin Name: JOOservices WordPress Core
 * Description: A PHP framework that standardises developer-facing contracts inside WordPress.
 * Version: 0.1.0
 * Author: Viet Vu
 * License: MIT
 * Requires PHP: 8.3
 * Requires at least: 6.9
 * Text Domain: jooservices-core
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

PHP
            . "\n" . $autoloadLine . "\n";
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function runTool(string $source, string $dest): array
    {
        $command = [PHP_BINARY, self::TOOL, $source, $dest];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);

        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output];
    }

    private static function remove(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $child = $path . '/' . $item;

            if (is_dir($child) && !is_link($child)) {
                self::remove($child);
            } else {
                unlink($child);
            }
        }

        rmdir($path);
    }
}
