<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cli;

use JOOservices\Core\Cli\CommandLine;
use JOOservices\Core\Cli\ContainerWarmCommand;
use JOOservices\Core\Cli\ContainerWarmResult;
use JOOservices\Core\Container\ContainerHash;
use JOOservices\Core\Container\ContainerLoader;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Clock;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ContainerWarmCommandTest extends TestCase
{
    private string $root;

    /** @var list<array{key: string, version: string}> */
    private array $active = [['key' => 'sample', 'version' => '1.4.0']];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/joos-warm-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
    }

    public function testItCompilesTheActiveModuleHashAndRemovesThePreviousArtifact(): void
    {
        $this->writeManifest();
        mkdir($this->root . '/build');
        file_put_contents($this->root . '/build/container-stale.php', 'stale');
        mkdir($this->root . '/build/container-decoy.php');
        $service = new ServiceDefinition(Clock::class, Clock::class);

        $result = $this->command([$service])->execute();

        $hash = ContainerHash::compute($this->modules(), $this->active);
        self::assertSame($hash, $result->hash());
        self::assertNotSame(ContainerHash::compute($this->modules()), $hash);
        $this->assertLine($result, CommandLine::SUCCESS, 'hash ' . $hash);
        self::assertFileDoesNotExist($this->root . '/build/container-stale.php');
        self::assertDirectoryExists($this->root . '/build/container-decoy.php');
        $artifact = $this->root . '/build/container-' . $hash . '.php';
        self::assertFileExists($artifact);
        self::assertStringContainsString(Clock::class, (string) file_get_contents($artifact));
    }

    public function testASecondWarmOverwritesTheCurrentArtifact(): void
    {
        $this->writeManifest();
        mkdir($this->root . '/build');
        $first = $this->command()->execute();
        $hash = $first->hash();
        self::assertIsString($hash);
        $artifact = $this->root . '/build/container-' . $hash . '.php';
        file_put_contents($artifact, 'marker');

        $second = $this->command()->execute();

        self::assertSame($hash, $second->hash());
        self::assertStringNotContainsString('marker', (string) file_get_contents($artifact));
    }

    public function testItCreatesTheBuildDirectoryWhenItIsMissing(): void
    {
        $this->writeManifest();

        $result = $this->command()->execute();

        $hash = ContainerHash::compute($this->modules(), $this->active);
        self::assertSame($hash, $result->hash());
        self::assertFileExists($this->root . '/build/container-' . $hash . '.php');
    }

    public function testADirectoryInPlaceOfTheArtifactIsRefused(): void
    {
        $this->writeManifest();
        mkdir($this->root . '/build');
        $hash = ContainerHash::compute($this->modules(), $this->active);
        mkdir($this->root . '/build/container-' . $hash . '.php');

        $result = $this->command()->execute();

        self::assertNull($result->hash());
        $this->assertLine($result, CommandLine::WARNING, 'The compiled container could not be written.');
        self::assertDirectoryExists($this->root . '/build/container-' . $hash . '.php');
    }

    public function testAnUnwritableArtifactIsRefused(): void
    {
        $this->writeManifest();
        mkdir($this->root . '/build');
        $hash = ContainerHash::compute($this->modules(), $this->active);
        $artifact = $this->root . '/build/container-' . $hash . '.php';
        file_put_contents($artifact, 'original');
        chmod($artifact, 0444);

        $result = $this->command()->execute();

        self::assertNull($result->hash());
        $this->assertLine($result, CommandLine::WARNING, 'The compiled container could not be written.');
        self::assertSame('original', file_get_contents($artifact));
    }

    public function testAFileInPlaceOfTheBuildDirectoryIsRefused(): void
    {
        $this->writeManifest();
        file_put_contents($this->root . '/build', 'not a directory');

        $result = $this->command()->execute();

        self::assertNull($result->hash());
        $this->assertLine(
            $result,
            CommandLine::WARNING,
            'The build directory could not be created, so the container was not compiled.',
        );
        self::assertSame('not a directory', file_get_contents($this->root . '/build'));
    }

    public function testAMissingManifestIsRefused(): void
    {
        $result = $this->command()->execute();

        self::assertNull($result->hash());
        $this->assertManifestRefusal($result);
    }

    public function testAMalformedManifestIsRefused(): void
    {
        file_put_contents($this->root . '/joos-modules.json', '{');

        $result = $this->command()->execute();

        self::assertNull($result->hash());
        $this->assertManifestRefusal($result);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheWarmedArtifactLoadsForTheSameActiveModules(): void
    {
        $this->writeManifest();
        mkdir($this->root . '/build');
        $service = new ServiceDefinition(Clock::class, Clock::class);

        $result = $this->command([$service])->execute();

        $hash = $result->hash();
        self::assertIsString($hash);
        $loaded = (new ContainerLoader($this->root))->load($this->active, [$service]);
        self::assertTrue($loaded->compiled);
        $clock = $loaded->container->get(Clock::class);
        self::assertInstanceOf(Clock::class, $clock);
        self::assertSame('fixture-clock', $clock->now());
    }

    private function assertLine(ContainerWarmResult $result, string $level, string $text): void
    {
        $lines = $result->lines();
        self::assertCount(1, $lines);
        self::assertSame($level, $lines[0]->level());
        self::assertSame($text, $lines[0]->text());
    }

    private function assertManifestRefusal(ContainerWarmResult $result): void
    {
        $this->assertLine(
            $result,
            CommandLine::WARNING,
            'The module manifest could not be read, so the container was not compiled.',
        );
    }

    /**
     * @param list<ServiceDefinition> $services
     */
    private function command(array $services = []): ContainerWarmCommand
    {
        return new ContainerWarmCommand($this->root, $this->active, $services);
    }

    /**
     * @return list<array{name: string, version: string}>
     */
    private function modules(): array
    {
        return [['name' => 'core', 'version' => '0.1.0']];
    }

    private function writeManifest(): void
    {
        file_put_contents(
            $this->root . '/joos-modules.json',
            json_encode(['modules' => $this->modules()], JSON_THROW_ON_ERROR),
        );
    }

    private function remove(string $path): void
    {
        if (is_file($path)) {
            chmod($path, 0644);
            unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        chmod($path, 0775);

        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $this->remove($path . '/' . $entry);
        }

        rmdir($path);
    }
}
