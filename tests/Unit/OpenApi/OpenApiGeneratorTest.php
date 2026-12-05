<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\OpenApi;

use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\OpenApi\OpenApiGenerator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class OpenApiGeneratorTest extends TestCase
{
    private const INPUT = <<<'JSON'
        {"type":"object","properties":{"name":{"type":"string"}},"required":["name"]}
        JSON;

    private const OUTPUT = <<<'JSON'
        {"type":"object","properties":{"id":{"type":"integer"}}}
        JSON;

    private string $dir;

    private OpenApiGenerator $generator;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/joos-openapi-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        file_put_contents($this->dir . '/input.json', self::INPUT);
        file_put_contents($this->dir . '/output.json', self::OUTPUT);

        $loader = new SchemaLoader('https://schemas.jooservices.com/core/', $this->dir);
        $this->generator = new OpenApiGenerator($loader, $this->dir, $this->catalogue());
    }

    protected function tearDown(): void
    {
        self::remove($this->dir);
    }

    public function testPathAndOperationIdAreDerivedFromTheKey(): void
    {
        $settings = CapabilityKey::fromString('settings.get@v1');
        self::assertSame('/joos/v1/settings.get/v1', OpenApiGenerator::path($settings));
        self::assertSame('settings_get_v1', OpenApiGenerator::operationId($settings));
        self::assertSame('/joos/v1/my-cap/v3', OpenApiGenerator::path(CapabilityKey::fromString('my-cap@v3')));
        self::assertSame('my_cap_v3', OpenApiGenerator::operationId(CapabilityKey::fromString('my-cap@v3')));
    }

    public function testAnEmptyRegistryProducesNoOperations(): void
    {
        $document = $this->generator->generate([]);

        self::assertSame('3.1.0', $document['openapi']);
        self::assertSame('JOOservices Core REST API', $document['info']['title']);
        self::assertSame([], $document['paths']);
        self::assertArrayHasKey('Problem', $document['components']['schemas']);
        self::assertArrayHasKey('FieldError', $document['components']['schemas']);
        self::assertArrayHasKey('Error400', $document['components']['responses']);
    }

    public function testARestContractProducesOneOperationWithItsSchemasAndErrors(): void
    {
        $document = $this->generator->generate([Fixtures::contract('settings.get@v1')]);

        $path = '/joos/v1/settings.get/v1';
        self::assertSame(['post'], array_keys($document['paths'][$path]));

        $operation = $document['paths'][$path]['post'];
        self::assertSame('settings_get_v1', $operation['operationId']);
        self::assertSame('Invoke settings.get@v1', $operation['summary']);
        self::assertTrue($operation['requestBody']['required']);

        self::assertEquals(
            json_decode(self::INPUT),
            $operation['requestBody']['content']['application/json']['schema'],
        );

        self::assertSame('#/components/responses/settings_get_v1', $operation['responses']['200']['$ref']);
        self::assertSame('#/components/responses/Error400', $operation['responses']['400']['$ref']);
        self::assertSame('#/components/responses/Error422', $operation['responses']['422']['$ref']);

        $success = $document['components']['responses']['settings_get_v1'];
        self::assertSame('Successful invocation of settings.get@v1', $success['description']);

        self::assertEquals(json_decode(self::OUTPUT), $success['content']['application/json']['schema']);
    }

    public function testErrorResponsesGroupTheCatalogueCodesByStatus(): void
    {
        $document = $this->generator->generate([]);

        $responses = $document['components']['responses'];
        self::assertSame('One; Two', $responses['Error400']['description']);

        self::assertSame(
            [
                'allOf' => [
                    ['$ref' => '#/components/schemas/Problem'],
                    ['type' => 'object', 'properties' => ['code' => ['enum' => ['joos.one', 'joos.two']]]],
                ],
            ],
            $responses['Error400']['content']['application/problem+json']['schema'],
        );
        self::assertSame('Three', $responses['Error422']['description']);
    }

    public function testANonRestContractProducesNoOperation(): void
    {
        $document = $this->generator->generate([Fixtures::contract('hidden.run@v1', rest: false)]);

        self::assertSame([], $document['paths']);
        self::assertArrayNotHasKey('hidden_run_v1', $document['components']['responses']);
    }

    public function testAnEmptyDocumentEncodesPathsAsAnObject(): void
    {
        $json = OpenApiGenerator::encode($this->generator->generate([]));

        self::assertStringContainsString('"paths": {}', $json);
        self::assertStringEndsWith("}\n", $json);
    }

    public function testASchemaThatIsNotAnObjectFailsNamingTheCapability(): void
    {
        file_put_contents($this->dir . '/scalar.json', 'true');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Capability "scalar.run@v1" references a schema that is not a JSON object: scalar.json',
        );

        $this->generator->generate([Fixtures::contract('scalar.run@v1', input: 'scalar.json')]);
    }

    public function testASchemaThatCannotBeReadFailsNamingTheCapability(): void
    {
        $generator = $this->generatorReadingFrom($this->dir . '/elsewhere');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Capability "read.run@v1" references a schema that cannot be read: input.json');

        $generator->generate([Fixtures::contract('read.run@v1')]);
    }

    public function testASchemaThatIsNotJsonFailsNamingTheCapability(): void
    {
        mkdir($this->dir . '/broken');
        file_put_contents($this->dir . '/broken/input.json', '{not json');
        $generator = $this->generatorReadingFrom($this->dir . '/broken');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Capability "json.run@v1" references a schema that is not valid JSON: input.json',
        );

        $generator->generate([Fixtures::contract('json.run@v1')]);
    }

    public function testAMissingSchemaFailsNamingTheCapability(): void
    {
        $contract = Fixtures::contract('broken.run@v1', input: 'missing.json');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Capability "broken.run@v1" references a schema that cannot be loaded: missing.json',
        );

        $this->generator->generate([$contract]);
    }

    /**
     * A generator whose loader validates the schemas in the fixture directory but
     * whose own read goes to another one, so the read and decode failures are reachable.
     */
    private function generatorReadingFrom(string $directory): OpenApiGenerator
    {
        $loader = new SchemaLoader('https://schemas.jooservices.com/core/', $this->dir);

        return new OpenApiGenerator($loader, $directory, $this->catalogue());
    }

    /**
     * @return list<array{code: string, title: string, status: int, detail: string}>
     */
    private function catalogue(): array
    {
        return [
            ['code' => 'joos.one', 'title' => 'One', 'status' => 400, 'detail' => 'One.'],
            ['code' => 'joos.two', 'title' => 'Two', 'status' => 400, 'detail' => 'Two.'],
            ['code' => 'joos.three', 'title' => 'Three', 'status' => 422, 'detail' => 'Three.'],
        ];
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
