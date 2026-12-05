<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tools;

use PHPUnit\Framework\TestCase;

final class OpenApiToolTest extends TestCase
{
    private const GENERATE = __DIR__ . '/../../../tools/openapi-generate';

    private const DRIFT = __DIR__ . '/../../../tools/openapi-drift';

    private const PARITY = __DIR__ . '/../../../tools/openapi-parity';

    private const VALIDATE = __DIR__ . '/../../../tools/openapi-validate';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/joos-openapi-tool-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        mkdir($this->dir . '/schemas');
        mkdir($this->dir . '/tests');
        file_put_contents(
            $this->dir . '/schemas/input.json',
            '{"type":"object","properties":{"name":{"type":"string"}}}',
        );
        file_put_contents(
            $this->dir . '/schemas/output.json',
            '{"type":"object","properties":{"id":{"type":"integer"}}}',
        );
        file_put_contents($this->dir . '/tests/SettingsTest.php', "<?php // 'settings.get@v1'\n");
        file_put_contents($this->dir . '/catalogue.json', json_encode([
            ['code' => 'joos.one', 'title' => 'One', 'status' => 400, 'detail' => 'One.'],
            ['code' => 'joos.two', 'title' => 'Two', 'status' => 422, 'detail' => 'Two.'],
        ], JSON_THROW_ON_ERROR));
        $this->writeRegistry([['key' => 'settings.get@v1', 'rest' => true, 'abilities' => true]]);
        file_put_contents($this->dir . '/registered-abilities.php', "<?php\n\nreturn ['settings.get@v1'];\n");
    }

    protected function tearDown(): void
    {
        self::remove($this->dir);
    }

    public function testRegeneratingAnUnchangedRegistryProducesIdenticalBytes(): void
    {
        [$firstStatus] = $this->runTool(self::GENERATE, $this->generateArgs());
        self::assertSame(0, $firstStatus);

        $first = (string) file_get_contents($this->dir . '/openapi.json');
        [$secondStatus] = $this->runTool(self::GENERATE, $this->generateArgs());

        self::assertSame(0, $secondStatus);
        self::assertSame($first, (string) file_get_contents($this->dir . '/openapi.json'));
    }

    public function testTheGeneratedContractValidatesAgainstTheOpenApiSchema(): void
    {
        $this->runTool(self::GENERATE, $this->generateArgs());

        [$status, $output] = $this->runTool(self::VALIDATE, $this->validateArgs());

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('PASS', $output);
    }

    public function testTheDriftGatePassesAfterGeneration(): void
    {
        $this->runTool(self::GENERATE, $this->generateArgs());

        [$status, $output] = $this->runTool(self::DRIFT, $this->driftArgs());

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('PASS', $output);
    }

    public function testTheDriftGateNamesTheCapabilityWhenItsSchemaIsDeleted(): void
    {
        $this->runTool(self::GENERATE, $this->generateArgs());
        unlink($this->dir . '/schemas/input.json');

        [$status, $output] = $this->runTool(self::DRIFT, $this->driftArgs());

        self::assertNotSame(0, $status);
        self::assertStringContainsString(
            'Capability "settings.get@v1" is missing its input schema "input.json".',
            $output,
        );
    }

    public function testTheDriftGateNamesTheCapabilityWhenItsEntryIsRemoved(): void
    {
        $this->runTool(self::GENERATE, $this->generateArgs());
        file_put_contents($this->dir . '/openapi.json', '{"paths":{}}');

        [$status, $output] = $this->runTool(self::DRIFT, $this->driftArgs());

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Capability "settings.get@v1" has no OpenAPI entry.', $output);
    }

    public function testTheParityGateNamesTheCapabilityMarkedButNotRegistered(): void
    {
        file_put_contents($this->dir . '/registered-abilities.php', "<?php\n\nreturn [];\n");

        [$status, $output] = $this->runTool(self::PARITY, $this->parityArgs());

        self::assertNotSame(0, $status);
        self::assertStringContainsString(
            'Capability "settings.get@v1" is marked for Abilities exposure but is not registered.',
            $output,
        );
    }

    /**
     * @param list<array{key: string, rest: bool, abilities: bool}> $capabilities
     */
    private function writeRegistry(array $capabilities): void
    {
        $items = '';

        foreach ($capabilities as $capability) {
            $items .= "    new \\JOOservices\\Core\\Capability\\Contract\\CapabilityContract(\n"
                . '        \\JOOservices\\Core\\Capability\\Contract\\CapabilityKey::fromString('
                . var_export($capability['key'], true) . "),\n"
                . "        new \\JOOservices\\Core\\Capability\\Contract\\"
                . "CapabilityHandlerReference('settings.get.handler'),\n"
                . "        new \\JOOservices\\Core\\Capability\\Contract\\SchemaReference('input.json'),\n"
                . "        new \\JOOservices\\Core\\Capability\\Contract\\SchemaReference('output.json'),\n"
                . "        new \\JOOservices\\Core\\Capability\\Contract\\PolicyRequirement('public'),\n"
                . "        \\JOOservices\\Core\\Capability\\Contract\\SideEffectClass::PURE,\n"
                . "        \\JOOservices\\Core\\Capability\\Contract\\TransactionMode::NONE,\n"
                . "        \\JOOservices\\Core\\Capability\\Contract\\IdempotencyRule::IDEMPOTENT,\n"
                . '        new \\JOOservices\\Core\\Capability\\Contract\\ExposureFlags('
                . ($capability['rest'] ? 'true' : 'false')
                . ', new \\JOOservices\\Core\\Capability\\Contract\\AbilityExposure('
                . ($capability['abilities'] ? 'true' : 'false')
                . ", false), false),\n"
                . "    ),\n";
        }

        $header = "<?php\n\ndeclare(strict_types=1);\n\nreturn [\n";
        file_put_contents($this->dir . '/registry.php', $header . $items . "];\n");
    }

    /**
     * @return list<string>
     */
    private function generateArgs(): array
    {
        return [
            $this->dir . '/registry.php',
            $this->dir . '/schemas',
            $this->dir . '/catalogue.json',
            $this->dir . '/openapi.json',
        ];
    }

    /**
     * @return list<string>
     */
    private function driftArgs(): array
    {
        return [
            $this->dir . '/registry.php',
            $this->dir . '/schemas',
            $this->dir . '/tests',
            $this->dir . '/openapi.json',
        ];
    }

    /**
     * @return list<string>
     */
    private function parityArgs(): array
    {
        return [
            $this->dir . '/registry.php',
            $this->dir . '/registered-abilities.php',
        ];
    }

    /**
     * @return list<string>
     */
    private function validateArgs(): array
    {
        return [
            dirname(__DIR__, 3) . '/contracts',
            $this->dir . '/openapi.json',
        ];
    }

    /**
     * @param list<string> $arguments
     * @return array{int, string}
     */
    private function runTool(string $tool, array $arguments): array
    {
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(array_merge([PHP_BINARY, $tool], $arguments), $descriptors, $pipes);
        self::assertIsResource($process);

        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $status = proc_close($process);

        return [$status, $output];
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
