<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Client;

use JOOservices\Core\Client\JsonValue;
use PHPUnit\Framework\TestCase;

/**
 * What the published client package holds, and what it must not.
 *
 * The generator is a tool of this repository. A package that shipped it would ship the
 * OpenAPI document, the PHP that reads it and a second way to produce a client, none of
 * which a caller installing the client has any use for.
 */
final class PublishedClientPackageTest extends TestCase
{
    private const PACKAGE = __DIR__ . '/../../../clients/typescript/package.json';

    public function testAC4ThePackageShipsTheBuiltClientAndNothingElse(): void
    {
        $manifest = $this->manifest();

        self::assertSame('@jooservices/core-client', $manifest['name'] ?? null);
        self::assertSame(['dist', 'README.md'], $manifest['files'] ?? null);
    }

    public function testAC4TheGeneratorIsNotADependencyOfThePackageAtAll(): void
    {
        $manifest = $this->manifest();
        $dependencies = $manifest['dependencies'] ?? [];

        // A client that pulled a generator in at install time would make every consumer
        // carry the tool that wrote it.
        self::assertSame([], is_array($dependencies) ? $dependencies : ['not a map']);

        // The compiler and the type declarations of the runtime the suite runs on: both
        // are tools of this repository, and neither is installed by a consumer.
        $development = $manifest['devDependencies'] ?? [];
        self::assertIsArray($development);
        self::assertSame(['@types/node', 'typescript'], array_keys($development));
    }

    public function testAC4TheGeneratorIsInThisRepositoryAndNotInThePackage(): void
    {
        $root = dirname(self::PACKAGE, 3);

        self::assertFileExists($root . '/tools/generate-client');
        self::assertFileDoesNotExist($root . '/clients/typescript/tools');

        // Nothing in the package generates anything: the sources are the transport, the
        // two generated modules and what re-exports them.
        $names = array_map(static fn (string $file): string => basename($file), $this->sourceFiles());
        sort($names);

        self::assertSame(['generated.ts', 'index.ts', 'transport.ts', 'version.ts'], $names);

        foreach ($this->sourceFiles() as $file) {
            $source = (string) file_get_contents($file);

            self::assertStringNotContainsString('readFile', $source, basename($file) . ' reads a file.');
            self::assertStringNotContainsString("from 'node:", $source, basename($file) . ' needs Node.');
        }
    }

    public function testWhatIsPublishedIsTheBuiltClientAndItsReadmeAlone(): void
    {
        // The suite, its fixtures and the compiler configuration live here because they
        // are how this repository proves the client; a consumer installs none of them.
        $manifest = $this->manifest();

        self::assertSame(['dist', 'README.md'], $manifest['files'] ?? null);
        self::assertSame('dist/index.js', $manifest['main'] ?? null);
        self::assertSame('dist/index.d.ts', $manifest['types'] ?? null);

        $scripts = JsonValue::map($manifest['scripts'] ?? null);

        self::assertSame(['build', 'typecheck', 'pretest', 'test'], array_keys($scripts));
    }

    public function testEveryVersionThePackageDependsOnIsExact(): void
    {
        // A range would make two installs of the same client build with two compilers.
        $development = $this->manifest()['devDependencies'] ?? [];

        foreach (JsonValue::map($development) as $package => $version) {
            self::assertIsString($version, $package . ' is not a version at all.');
            self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version, $package);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        $json = file_get_contents(self::PACKAGE);

        self::assertIsString($json);

        return JsonValue::map(json_decode($json, true));
    }

    /**
     * @return list<string>
     */
    private function sourceFiles(): array
    {
        $files = glob(dirname(self::PACKAGE) . '/src/*.ts');

        self::assertIsArray($files);
        self::assertNotSame([], $files);

        return $files;
    }
}
