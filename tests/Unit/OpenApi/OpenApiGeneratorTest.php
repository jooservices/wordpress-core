<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\OpenApi;

use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Pagination\Pagination;
use JOOservices\Core\Http\CapabilityRoute;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\OpenApi\OpenApiGenerator;
use PHPUnit\Framework\TestCase;
use stdClass;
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
        // The path is the REST namespace followed by the route the adapter registers,
        // so a reader of the contract sends to a URL that exists.
        self::assertSame('/joos/v1/capabilities/settings/get/v1', OpenApiGenerator::path($settings));
        self::assertSame(
            '/joos/v1' . CapabilityRoute::path($settings),
            OpenApiGenerator::path($settings),
        );
        self::assertSame('settings_get_v1', OpenApiGenerator::operationId($settings));
        $other = CapabilityKey::fromString('my-cap@v3');
        self::assertSame('/joos/v1/capabilities/my-cap/v3', OpenApiGenerator::path($other));
        self::assertSame('my_cap_v3', OpenApiGenerator::operationId(CapabilityKey::fromString('my-cap@v3')));
    }

    public function testACapabilityWhoseInputDeclaresNoPropertiesDescribesNoQuery(): void
    {
        file_put_contents($this->dir . '/empty-input.json', '{"type": "object"}');
        $contract = Fixtures::contract('settings.ping@v1', input: 'empty-input.json');

        $document = $this->generator->generate([$contract]);
        $operation = $document['paths']['/joos/v1/capabilities/settings/ping/v1']['get'];

        self::assertSame([], $operation['parameters'] ?? null);
    }

    public function testAPaginatedCapabilityDescribesItsCursorAndPageSize(): void
    {
        // The client reads paging from the description, so a list operation that forgot
        // to declare the parameters cannot exist: they are generated from the contract.
        $contract = Fixtures::contract('jobs.list@v1', pagination: new Pagination(25, 100));

        $operation = $this->generator->generate([$contract])['paths']['/joos/v1/capabilities/jobs/list/v1']['get'];
        $parameters = $operation['parameters'] ?? null;
        self::assertIsArray($parameters);
        $byName = [];

        foreach ($parameters as $parameter) {
            $byName[$parameter['name']] = $parameter;
        }

        self::assertArrayHasKey('cursor', $byName);
        self::assertArrayHasKey('pageSize', $byName);
        self::assertFalse($byName['cursor']['required']);
        self::assertSame('query', $byName['cursor']['in']);
        $size = $byName['pageSize']['schema'];
        self::assertInstanceOf(stdClass::class, $size);
        self::assertSame(25, $size->default);
        self::assertSame(100, $size->maximum);
    }

    public function testACapabilityThatAnswersWholeDescribesNoPaging(): void
    {
        $operation = $this->generator->generate([Fixtures::contract('settings.get@v1')])
            ['paths']['/joos/v1/capabilities/settings/get/v1']['get'];

        foreach ($operation['parameters'] ?? [] as $parameter) {
            self::assertNotSame('cursor', $parameter['name']);
            self::assertNotSame('pageSize', $parameter['name']);
        }
    }

    public function testACapabilityThatWritesIsDescribedAsAPostWithARequestBody(): void
    {
        $contract = Fixtures::contract('settings.save@v1', sideEffect: SideEffectClass::LOCAL_WRITE);
        $document = $this->generator->generate([$contract]);

        $path = '/joos/v1/capabilities/settings/save/v1';
        self::assertSame(['post'], array_keys($document['paths'][$path]));

        $operation = $document['paths'][$path]['post'];
        self::assertArrayNotHasKey('parameters', $operation);
        $requestBody = $operation['requestBody'] ?? null;
        self::assertIsArray($requestBody);
        self::assertTrue($requestBody['required']);
        self::assertEquals(json_decode(self::INPUT), $requestBody['content']['application/json']['schema']);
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
        $contract = Fixtures::contract('settings.get@v1');
        $document = $this->generator->generate([$contract]);

        $path = '/joos/v1/capabilities/settings/get/v1';
        // A capability without side effects is a GET, as the adapter registers it, and
        // a GET reads its input from the query string rather than from a body.
        self::assertSame(['get'], array_keys($document['paths'][$path]));

        $operation = $document['paths'][$path]['get'];
        self::assertSame('settings_get_v1', $operation['operationId']);
        self::assertSame('Invoke settings.get@v1', $operation['summary']);
        self::assertArrayNotHasKey('requestBody', $operation);

        $declared = json_decode(self::INPUT);
        self::assertInstanceOf(stdClass::class, $declared);
        self::assertInstanceOf(stdClass::class, $declared->properties);
        self::assertIsArray($declared->required);
        $expected = [];

        foreach (get_object_vars($declared->properties) as $name => $property) {
            $expected[] = [
                'name' => $name,
                'in' => 'query',
                'required' => in_array($name, $declared->required, true),
                'schema' => $property,
            ];
        }

        $parameters = $operation['parameters'] ?? null;
        self::assertIsArray($parameters);
        self::assertEquals($expected, $parameters);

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
