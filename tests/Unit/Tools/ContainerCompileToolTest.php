<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tools;

use PHPUnit\Framework\TestCase;

final class ContainerCompileToolTest extends TestCase
{
    private const TOOL = __DIR__ . '/../../../tools/container-compile';

    private const CHECK = __DIR__ . '/../../../tools/check-container-compile';

    private const PROBE = __DIR__ . '/../../../tools/container-compile-probe.php';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/joos-container-tool-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->writeManifest([
            ['name' => 'core', 'version' => '0.1.0'],
        ]);
    }

    protected function tearDown(): void
    {
        self::remove($this->dir);
    }

    public function testTheToolReportsTheSameHashAndWritesIdenticalOutputOnTwoRuns(): void
    {
        [$firstStatus, $firstOutput] = $this->runTool(self::TOOL);
        $firstHash = $this->hashFrom($firstOutput);
        $firstFile = $this->containerFile();

        self::assertSame(0, $firstStatus, $firstOutput);
        self::assertNotSame('', $firstHash);
        self::assertFileExists($firstFile);

        $firstBytes = (string) file_get_contents($firstFile);

        [$secondStatus, $secondOutput] = $this->runTool(self::TOOL);
        $secondHash = $this->hashFrom($secondOutput);

        self::assertSame(0, $secondStatus, $secondOutput);
        self::assertSame($firstHash, $secondHash);
        self::assertSame($firstBytes, (string) file_get_contents($firstFile));
    }

    public function testTheToolRemovesStaleContainerFiles(): void
    {
        $build = $this->dir . '/build';
        mkdir($build);
        file_put_contents($build . '/container-stale.php', "<?php\n");

        [$status, $output] = $this->runTool(self::TOOL);

        self::assertSame(0, $status, $output);
        self::assertFileDoesNotExist($build . '/container-stale.php');
        self::assertCount(1, glob($build . '/container-*.php') ?: []);
    }

    public function testTheStructuralCheckPassesOnTheBuiltArtifact(): void
    {
        $this->runTool(self::TOOL);

        [$status, $output] = $this->runTool(self::CHECK);

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('PASS', $output);
    }

    public function testTheProbeRunsTheArtifactInAProcessWithoutSymfony(): void
    {
        $this->runTool(self::TOOL);

        [$status, $output] = $this->runTool(self::PROBE);

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('OK', $output);
    }

    public function testTheStructuralCheckFailsWhenTheHashDoesNotMatch(): void
    {
        [$status, $output] = $this->runTool(self::CHECK);

        self::assertNotSame(0, $status);
        self::assertStringContainsString('FAIL', $output);
    }

    /**
     * @param list<array{name: string, version: string}> $modules
     */
    private function writeManifest(array $modules): void
    {
        file_put_contents(
            $this->dir . '/joos-modules.json',
            json_encode(['modules' => $modules], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
        );
    }

    /**
     * @return array{int, string}
     */
    private function runTool(string $tool): array
    {
        $command = array_merge(
            [PHP_BINARY, $tool],
            [$this->dir . '/joos-modules.json', $this->dir . '/build'],
        );
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);

        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $status = proc_close($process);

        return [$status, $output];
    }

    private function hashFrom(string $output): string
    {
        if (preg_match('/hash ([0-9a-f]{16})/', $output, $matches) !== 1) {
            self::fail('The tool output does not report a 16-character hash: ' . $output);
        }

        return $matches[1];
    }

    private function containerFile(): string
    {
        $files = glob($this->dir . '/build/container-*.php') ?: [];

        self::assertCount(1, $files);

        return $files[0];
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
