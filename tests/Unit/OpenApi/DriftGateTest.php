<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\OpenApi;

use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\OpenApi\DriftGate;
use PHPUnit\Framework\TestCase;

final class DriftGateTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/joos-drift-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        mkdir($this->dir . '/tests');
        mkdir($this->dir . '/tests/nested');
        file_put_contents($this->dir . '/input.json', '{"type":"object"}');
        file_put_contents($this->dir . '/output.json', '{"type":"object"}');
        file_put_contents($this->dir . '/tests/SettingsTest.php', "<?php // 'settings.get@v1'\n");
        file_put_contents($this->dir . '/tests/nested/OtherTest.php', "<?php\n");
        file_put_contents($this->dir . '/tests/readme.txt', 'not a test');
        file_put_contents($this->dir . '/openapi.json', json_encode([
            'paths' => [
                '/joos/v1/settings.get/v1' => ['post' => ['operationId' => 'settings_get_v1']],
            ],
        ], JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        self::remove($this->dir);
    }

    public function testPassesWhenSchemaTestAndEntryAreAllPresent(): void
    {
        self::assertSame([], $this->gate()->failures([Fixtures::contract('settings.get@v1')]));
    }

    public function testFailsNamingTheCapabilityWhenTheInputSchemaIsMissing(): void
    {
        $failures = $this->gate()->failures([Fixtures::contract('settings.get@v1', input: 'missing.json')]);

        self::assertSame(
            ['Capability "settings.get@v1" is missing its input schema "missing.json".'],
            $failures,
        );
    }

    public function testFailsNamingTheCapabilityWhenTheOutputSchemaIsMissing(): void
    {
        $failures = $this->gate()->failures([Fixtures::contract('settings.get@v1', output: 'missing.json')]);

        self::assertSame(
            ['Capability "settings.get@v1" is missing its output schema "missing.json".'],
            $failures,
        );
    }

    public function testFailsNamingTheCapabilityWhenNoTestMentionsIt(): void
    {
        unlink($this->dir . '/tests/SettingsTest.php');

        self::assertSame(
            ['Capability "settings.get@v1" has no test.'],
            $this->gate()->failures([Fixtures::contract('settings.get@v1')]),
        );
    }

    public function testFailsNamingTheCapabilityWhenItsEntryIsMissing(): void
    {
        file_put_contents($this->dir . '/openapi.json', '{"paths":{}}');

        self::assertSame(
            ['Capability "settings.get@v1" has no OpenAPI entry.'],
            $this->gate()->failures([Fixtures::contract('settings.get@v1')]),
        );
    }

    public function testANonRestCapabilityIsNotChecked(): void
    {
        self::assertSame([], $this->gate()->failures([Fixtures::contract('hidden.run@v1', rest: false)]));
    }

    public function testANonexistentTestsDirectoryCountsAsNoTest(): void
    {
        $gate = new DriftGate(
            new SchemaLoader('https://schemas.jooservices.com/core/', $this->dir),
            $this->dir . '/no-such-tests',
            $this->dir . '/openapi.json',
        );

        self::assertSame(
            ['Capability "settings.get@v1" has no test.'],
            $gate->failures([Fixtures::contract('settings.get@v1')]),
        );
    }

    public function testAMissingOpenApiFileTreatsEveryEntryAsMissing(): void
    {
        $gate = new DriftGate(
            new SchemaLoader('https://schemas.jooservices.com/core/', $this->dir),
            $this->dir . '/tests',
            $this->dir . '/missing.json',
        );

        self::assertSame(
            ['Capability "settings.get@v1" has no OpenAPI entry.'],
            $gate->failures([Fixtures::contract('settings.get@v1')]),
        );
    }

    public function testAMalformedOpenApiFileTreatsEveryEntryAsMissing(): void
    {
        foreach (
            [
            '{not json',
            '{"paths":"x"}',
            '{"paths":["x"]}',
            '{"paths":{"/x":{"get":{}}}}',
            '{"paths":{"/x":{"post":{"operationId":1}}}}',
            ] as $contents
        ) {
            file_put_contents($this->dir . '/openapi.json', $contents);

            self::assertSame(
                ['Capability "settings.get@v1" has no OpenAPI entry.'],
                $this->gate()->failures([Fixtures::contract('settings.get@v1')]),
                $contents,
            );
        }
    }

    private function gate(): DriftGate
    {
        return new DriftGate(
            new SchemaLoader('https://schemas.jooservices.com/core/', $this->dir),
            $this->dir . '/tests',
            $this->dir . '/openapi.json',
        );
    }

    private static function remove(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $name) {
            $child = $path . '/' . $name;

            if (is_dir($child)) {
                self::remove($child);
            } else {
                unlink($child);
            }
        }

        rmdir($path);
    }
}
