<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use InvalidArgumentException;
use JOOservices\Core\Module\CoreVersion;
use PHPUnit\Framework\TestCase;

final class CoreVersionTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/joos-core-version-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $paths = glob($this->directory . '/*');

        if ($paths !== false) {
            foreach ($paths as $path) {
                unlink($path);
            }
        }

        rmdir($this->directory);
    }

    public function testTheRunningCoreVersionIsThePluginHeader(): void
    {
        $plugin = dirname(__DIR__, 3) . '/jooservices-core.php';
        $version = CoreVersion::fromPluginHeader($plugin);
        $header = (string) file_get_contents($plugin, false, null, 0, 8192);

        self::assertMatchesRegularExpression(
            '/\A(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})\z/',
            $version,
        );
        self::assertStringContainsString('Version: ' . $version, $header);
    }

    public function testAHeaderLineIsReadWithOrWithoutACommentMark(): void
    {
        self::assertSame('3.1.4', CoreVersion::fromPluginHeader($this->write("<?php\n * Version: 3.1.4\n")));
        self::assertSame('3.1.4', CoreVersion::fromPluginHeader($this->write("Version: 3.1.4\n")));
        self::assertSame('3.1.4', CoreVersion::fromPluginHeader($this->write("version:3.1.4\r\n")));
    }

    public function testTheFirstHeaderInTheFirstEightKilobytesWins(): void
    {
        $early = "Version: 2.0.0\n" . str_repeat(' ', 9000) . "\nVersion: 9.9.9\n";
        $late = str_repeat(' ', 8192) . "\nVersion: 2.0.0\n";

        self::assertSame('2.0.0', CoreVersion::fromPluginHeader($this->write($early)));

        try {
            CoreVersion::fromPluginHeader($this->write($late, 'late.php'));
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('does not declare Version', $exception->getMessage());

            return;
        }

        self::fail('A Version past the first 8KB should have been ignored.');
    }

    public function testAMissingOrUnstableHeaderIsRefused(): void
    {
        $missing = $this->directory . '/absent.php';
        $unstable = $this->write("Version: 1.2\n");
        $blank = $this->write("<?php\n", 'blank.php');

        foreach (
            [
                $missing => 'could not be read',
                $unstable => 'not a Core version',
                $blank => 'does not declare Version',
            ] as $path => $fragment
        ) {
            $refused = false;

            try {
                CoreVersion::fromPluginHeader($path);
            } catch (InvalidArgumentException $exception) {
                $refused = true;
                self::assertStringContainsString($fragment, $exception->getMessage());
                self::assertStringContainsString($path, $exception->getMessage());
            }

            self::assertTrue($refused, $path);
        }
    }

    private function write(string $contents, string $name = 'plugin.php'): string
    {
        $path = $this->directory . '/' . $name;
        file_put_contents($path, $contents);

        return $path;
    }
}
