<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Client;

use InvalidArgumentException;
use JOOservices\Core\Client\JsonValue;
use JOOservices\Core\Client\TypeScriptClientGenerator;
use PHPUnit\Framework\TestCase;

/**
 * The client, written from the document and from nothing else.
 *
 * Every test here reads the generated text, because that text is the deliverable: a
 * caller's compiler reads it, and nothing else in this repository does.
 */
final class TypeScriptClientGeneratorTest extends TestCase
{
    public function testAC1EveryCapabilityOfTheDocumentIsOneMethodWithItsTwoTypes(): void
    {
        $client = (new TypeScriptClientGenerator($this->document()))->generate();

        self::assertStringContainsString('export type SettingsGetV1Input = {', $client);
        self::assertStringContainsString('export type SettingsGetV1Output = {', $client);
        self::assertStringContainsString('async settingsGetV1(input: SettingsGetV1Input', $client);
        self::assertStringContainsString('export type RoleCreateV1Input = {', $client);
        self::assertStringContainsString('async roleCreateV1(input: RoleCreateV1Input', $client);
        // One method each, and no method for anything the document does not hold.
        self::assertSame(2, substr_count($client, '    async '));
    }

    public function testEveryKeyHasItsMethodByItsExactKeyAndNoOtherKeyDoes(): void
    {
        $client = (new TypeScriptClientGenerator($this->document()))->generate();

        // A method name folds the key's punctuation away, so the key is read from the map
        // and never rebuilt from a name: settings_get@v1 would otherwise run settings.get@v1.
        self::assertStringContainsString(
            "export const CAPABILITY_METHODS = {\n    'settings.get@v1': 'settingsGetV1',\n"
            . "    'role.create@v1': 'roleCreateV1',\n} as const satisfies Record<string, keyof CoreClient>;",
            $client,
        );
        self::assertStringNotContainsString("'settings_get@v1'", $client);
    }

    public function testAC1TheTypesAreTheOnesTheSchemasDescribe(): void
    {
        $client = (new TypeScriptClientGenerator($this->document()))->generate();

        // A read takes its query parameters as one object, with the required ones
        // required; a write takes the body its schema describes.
        self::assertStringContainsString("export type SettingsGetV1Input = {\n    key: string;\n};", $client);
        self::assertStringContainsString(
            "export type RoleCreateV1Input = {\n    slug: string;\n    name?: string;\n"
            . "    capabilities?: Record<string, boolean>;\n};",
            $client,
        );
        self::assertStringContainsString(
            "export type RoleCreateV1Output = {\n    slug: string;\n    capabilities: Record<string, boolean>;\n};",
            $client,
        );
    }

    public function testTheMethodCarriesWhatTheTransportNeedsToSendTheCall(): void
    {
        $client = (new TypeScriptClientGenerator($this->document()))->generate();

        self::assertStringContainsString("capability: 'settings.get@v1',", $client);
        self::assertStringContainsString("path: '/joos/v1/capabilities/settings/get/v1',", $client);
        self::assertStringContainsString("method: 'GET',", $client);
        self::assertStringContainsString('query: true,', $client);
        self::assertStringContainsString("method: 'POST',", $client);
        self::assertStringContainsString('query: false,', $client);
    }

    public function testAC2TheSameDocumentWritesTheSameBytes(): void
    {
        $document = $this->document();

        self::assertSame(
            (new TypeScriptClientGenerator($document))->generate(),
            (new TypeScriptClientGenerator($document))->generate(),
        );
    }

    public function testAC3ASchemaThatChangesChangesTheClient(): void
    {
        $before = (new TypeScriptClientGenerator($this->document()))->generate();
        $document = $this->documentWith(
            ['paths', '/joos/v1/capabilities/settings/get/v1', 'get', 'parameters'],
            [
                ['name' => 'key', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string']],
                ['name' => 'context', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']],
            ],
        );

        $after = (new TypeScriptClientGenerator($document))->generate();

        self::assertNotSame($before, $after);
        self::assertStringContainsString('context?: string;', $after);
        self::assertStringNotContainsString('context?: string;', $before);
    }

    public function testAC3ACapabilityThatIsRemovedLeavesTheClient(): void
    {
        $document = $this->documentWithout(['paths', '/joos/v1/capabilities/role/create/v1']);

        $after = (new TypeScriptClientGenerator($document))->generate();

        self::assertStringNotContainsString('roleCreateV1', $after);
        self::assertStringContainsString('settingsGetV1', $after);
    }

    public function testADocumentWithNoOperationGeneratesNoClient(): void
    {
        // A client with no method would type-check and do nothing, which is worse than
        // saying the document is not one a client can be written from.
        $this->expectException(InvalidArgumentException::class);

        (new TypeScriptClientGenerator(['paths' => []]))->generate();
    }

    public function testAMethodTheClientCannotReachIsLeftOut(): void
    {
        // The transport sends a read or a write. A document naming another method is
        // describing something this client does not do, and inventing a method for it
        // would be a client that compiles and cannot work.
        $document = $this->documentWith(
            ['paths', '/joos/v1/capabilities/settings/get/v1', 'delete'],
            [
                'operationId' => 'settings_delete_v1',
                'summary' => 'Invoke settings.delete@v1',
                'responses' => [],
            ],
        );

        $client = (new TypeScriptClientGenerator($document))->generate();

        self::assertStringNotContainsString('settingsDeleteV1', $client);
    }

    public function testTheTransportIsImportedByThePathTheEmittedModuleWillHave(): void
    {
        // Node resolves a relative specifier literally, so an extensionless import
        // compiles and then fails to load: a package that passes every check and that
        // no consumer can import.
        $client = (new TypeScriptClientGenerator($this->document()))->generate();

        self::assertStringContainsString("from './transport.js';", $client);
        self::assertStringNotContainsString("from './transport';", $client);
    }

    public function testTheGeneratedFileSaysItIsGeneratedAndWhatFromIt(): void
    {
        $client = (new TypeScriptClientGenerator($this->document()))->generate();

        self::assertStringContainsString('Generated from contracts/openapi.json', $client);
        self::assertStringContainsString('Do not edit', $client);
        // Nothing of the moment it was written: a stamp would make every run differ.
        self::assertStringNotContainsString((string) date('Y'), explode("\n*/", $client)[0]);
    }

    public function testADocumentWhoseShapeIsNotTheOneCoreWritesIsReadAsFarAsItGoes(): void
    {
        // Nothing but Core writes the document this generator reads, so a document of
        // another shape is a mistake rather than a case to support. What it must not do
        // is throw: the generator says what it could read and leaves the rest unknown.
        $client = (new TypeScriptClientGenerator([
            'paths' => [
                '/joos/v1/capabilities/odd/read/v1' => [
                    'get' => [
                        'operationId' => 'odd_read_v1',
                        // No summary: the capability is then named by its operation id.
                        'responses' => ['200' => ['content' => ['application/json' => ['schema' => true]]]],
                        'parameters' => 'not a list',
                    ],
                ],
                '/joos/v1/capabilities/odd/write/v1' => [
                    'post' => [
                        'operationId' => 'odd_write_v1',
                        'summary' => 'Invoke odd.write@v1',
                        // No response at all, and a parameter that names nothing.
                        'responses' => [],
                        'parameters' => [['in' => 'query'], 'not a parameter'],
                    ],
                ],
                '/joos/v1/capabilities/odd/broken/v1' => 'not a path item',
            ],
        ]))->generate();

        self::assertStringContainsString('async oddReadV1(input: OddReadV1Input', $client);
        self::assertStringContainsString('export type OddReadV1Output = unknown;', $client);
        self::assertStringContainsString('export type OddWriteV1Input = Record<string, unknown>;', $client);
        self::assertStringContainsString('export type OddWriteV1Output = unknown;', $client);
        self::assertStringContainsString("capability: 'odd_read_v1',", $client);
        self::assertSame(2, substr_count($client, '    async '));
    }

    public function testAResponseThatNamesAComponentTheDocumentDoesNotHoldIsUnknown(): void
    {
        $document = $this->documentWith(
            ['paths', '/joos/v1/capabilities/settings/get/v1', 'get', 'responses', '200'],
            ['$ref' => '#/components/responses/nothing_here'],
        );

        $client = (new TypeScriptClientGenerator($document))->generate();

        self::assertStringContainsString('export type SettingsGetV1Output = unknown;', $client);
    }

    public function testAResponseThatIsNotEvenAnObjectIsUnknown(): void
    {
        $document = $this->documentWith(
            ['paths', '/joos/v1/capabilities/settings/get/v1', 'get', 'responses', '200'],
            'not a response',
        );

        $client = (new TypeScriptClientGenerator($document))->generate();

        self::assertStringContainsString('export type SettingsGetV1Output = unknown;', $client);
    }

    public function testAComponentThatIsNotAnObjectIsReadAsNothing(): void
    {
        $document = $this->documentWith(['components', 'responses', 'settings_get_v1'], 'not a response');

        $client = (new TypeScriptClientGenerator($document))->generate();

        self::assertStringContainsString('export type SettingsGetV1Output = unknown;', $client);
    }

    public function testAnOperationThatIsNotAnObjectIsNoOperation(): void
    {
        $document = $this->documentWith(
            ['paths', '/joos/v1/capabilities/settings/get/v1', 'get'],
            'not an operation',
        );

        $client = (new TypeScriptClientGenerator($document))->generate();

        self::assertStringNotContainsString('settingsGetV1', $client);
        self::assertStringContainsString('roleCreateV1', $client);
    }

    public function testADocumentWhosePathsAreNotAMapHoldsNoOperation(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TypeScriptClientGenerator(['paths' => 'not a map'])) ->generate();
    }

    public function testAReferenceThatRunsThroughSomethingThatIsNotAnObjectIsUnknown(): void
    {
        // The reference names a path deeper than the document goes: the step it cannot
        // take is answered as nothing rather than followed into a value.
        $document = $this->documentWith(['components', 'responses', 'settings_get_v1'], 'not a response');
        $document = self::put(
            $document,
            ['paths', '/joos/v1/capabilities/settings/get/v1', 'get', 'responses', '200'],
            ['$ref' => '#/components/responses/settings_get_v1/content/application/json'],
            true,
        );

        $client = (new TypeScriptClientGenerator($document))->generate();

        self::assertStringContainsString('export type SettingsGetV1Output = unknown;', $client);
    }

    public function testADocumentWithNoTitleOrVersionStillSaysWhatItIs(): void
    {
        $document = $this->documentWithout(['info']);

        $client = (new TypeScriptClientGenerator($document))->generate();

        self::assertStringContainsString('JOOservices Core 0.0.0', $client);
    }

    public function testARequestBodyThatNoSchemaConstrainsIsUnknown(): void
    {
        // A boolean schema allows everything or nothing; neither is a shape a caller can
        // be given members for, so the input of that capability is unknown.
        $document = $this->documentWith(
            [
                'paths', '/joos/v1/capabilities/role/create/v1', 'post',
                'requestBody', 'content', 'application/json', 'schema',
            ],
            true,
        );

        $client = (new TypeScriptClientGenerator($document))->generate();

        self::assertStringContainsString('export type RoleCreateV1Input = unknown;', $client);
    }

    /**
     * The document Core writes, with one value put at a path of it, so a test says what
     * it changed and nothing else.
     *
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private function documentWith(array $path, mixed $value): array
    {
        return self::put($this->document(), $path, $value, true);
    }

    /**
     * The document Core writes, without the member at a path of it.
     *
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private function documentWithout(array $path): array
    {
        return self::put($this->document(), $path, null, false);
    }

    /**
     * @param array<string, mixed> $map
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private static function put(array $map, array $path, mixed $value, bool $keep): array
    {
        $name = array_shift($path);

        if ($name === null) {
            return $map;
        }

        if ($path !== []) {
            $map[$name] = self::put(JsonValue::map($map[$name] ?? null), $path, $value, $keep);

            return $map;
        }

        if ($keep) {
            $map[$name] = $value;
        } else {
            unset($map[$name]);
        }

        return $map;
    }

    /**
     * A document of two operations, one read and one write, shaped exactly as the one
     * Core generates.
     *
     * @return array<string, mixed>
     */
    private function document(): array
    {
        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'JOOservices Core REST API', 'version' => '1.0.0'],
            'paths' => [
                '/joos/v1/capabilities/settings/get/v1' => [
                    'get' => [
                        'operationId' => 'settings_get_v1',
                        'summary' => 'Invoke settings.get@v1',
                        'responses' => ['200' => ['$ref' => '#/components/responses/settings_get_v1']],
                        'parameters' => [
                            [
                                'name' => 'key',
                                'in' => 'query',
                                'required' => true,
                                'schema' => ['type' => 'string'],
                            ],
                        ],
                    ],
                ],
                '/joos/v1/capabilities/role/create/v1' => [
                    'post' => [
                        'operationId' => 'role_create_v1',
                        'summary' => 'Invoke role.create@v1',
                        'responses' => ['200' => ['$ref' => '#/components/responses/role_create_v1']],
                        'requestBody' => [
                            'required' => true,
                            'content' => ['application/json' => ['schema' => [
                                'type' => 'object',
                                'required' => ['slug'],
                                'properties' => [
                                    'slug' => ['type' => 'string'],
                                    'name' => ['type' => 'string'],
                                    'capabilities' => [
                                        'type' => 'object',
                                        'additionalProperties' => ['type' => 'boolean'],
                                    ],
                                ],
                            ]]],
                        ],
                    ],
                ],
            ],
            'components' => [
                'responses' => [
                    'settings_get_v1' => [
                        'description' => 'Successful invocation of settings.get@v1',
                        'content' => ['application/json' => ['schema' => [
                            'type' => 'object',
                            'required' => ['key', 'value'],
                            'properties' => ['key' => ['type' => 'string'], 'value' => []],
                        ]]],
                    ],
                    'role_create_v1' => [
                        'description' => 'Successful invocation of role.create@v1',
                        'content' => ['application/json' => ['schema' => [
                            'type' => 'object',
                            'required' => ['slug', 'capabilities'],
                            'properties' => [
                                'slug' => ['type' => 'string'],
                                'capabilities' => [
                                    'type' => 'object',
                                    'additionalProperties' => ['type' => 'boolean'],
                                ],
                            ],
                        ]]],
                    ],
                ],
            ],
        ];
    }
}
