<?php

declare(strict_types=1);

namespace JOOservices\Core\Client;

use InvalidArgumentException;

/**
 * The TypeScript client, written from the OpenAPI document and from nothing else.
 *
 * A hand-written client drifts the first time a schema changes, and a caller finds out
 * at runtime. This writes one method per capability and the types of its input and its
 * answer, so the client is wrong only if the document is.
 *
 * The output is deterministic: the operations are written in the order the document
 * lists them, nothing is stamped with a time or a version of this tool, and the same
 * document therefore produces a byte-identical file. That is what lets the gate generate
 * it twice and compare.
 *
 * The import of the transport carries the .js extension the emitted module will have,
 * because Node resolves a relative specifier literally: an extensionless one compiles
 * and then fails to load, which is a package no consumer can import.
 */
final readonly class TypeScriptClientGenerator
{
    /** The method every capability is reached by, derived from its route. */
    private const METHODS = ['get' => 'GET', 'post' => 'POST'];

    /**
     * @param array<string, mixed> $document the OpenAPI document, decoded
     */
    public function __construct(private array $document)
    {
    }

    /**
     * The generated module: the types, then the client whose methods use them.
     */
    public function generate(): string
    {
        $operations = $this->operations();

        if ($operations === []) {
            throw new InvalidArgumentException('An OpenAPI document with no operation generates no client.');
        }

        return $this->header()
            . "\n" . $this->types($operations)
            . "\n" . $this->client($operations)
            . "\n" . $this->methodMap($operations);
    }

    /**
     * Every operation of the document, as the generator needs it: the capability it runs,
     * the route, the HTTP method, the name its members are written under, and the two
     * schemas.
     *
     * @return list<array{capability: string, path: string, method: string, name: string,
     *     input: array<string, mixed>|bool, output: array<string, mixed>|bool, query: bool}>
     */
    private function operations(): array
    {
        $operations = [];

        foreach (JsonValue::map(JsonValue::at($this->document, 'paths')) as $path => $byMethod) {
            foreach (JsonValue::map($byMethod) as $method => $item) {
                $verb = self::METHODS[$method] ?? null;

                if ($verb === null || !is_array($item)) {
                    continue;
                }

                $operation = JsonValue::map($item);

                $operations[] = [
                    'capability' => self::capabilityOf($operation),
                    'path' => $path,
                    'method' => $verb,
                    'name' => self::nameOf($operation),
                    'input' => $this->inputOf($operation),
                    'output' => $this->outputOf($operation),
                    'query' => $verb === 'GET',
                ];
            }
        }

        return $operations;
    }

    private function header(): string
    {
        $title = JsonValue::text(JsonValue::at($this->document, 'info', 'title'), 'JOOservices Core');
        $version = JsonValue::text(JsonValue::at($this->document, 'info', 'version'), '0.0.0');

        return <<<TS
            /**
             * {$title} {$version}
             *
             * Generated from contracts/openapi.json by tools/generate-client. Do not edit:
             * change the capability or its schema and generate it again.
             */

            import { CoreTransport, type CoreRequest } from './transport.js';

            TS;
    }

    /**
     * @param list<array{capability: string, path: string, method: string, name: string,
     *     input: array<string, mixed>|bool, output: array<string, mixed>|bool, query: bool}> $operations
     */
    private function types(array $operations): string
    {
        $written = [];

        foreach ($operations as $operation) {
            $written[] = sprintf(
                "/** The input of %s. */\nexport type %sInput = %s;\n",
                $operation['capability'],
                $operation['name'],
                TypeScriptTypes::of($operation['input'], 0),
            );
            $written[] = sprintf(
                "/** What %s answers. */\nexport type %sOutput = %s;\n",
                $operation['capability'],
                $operation['name'],
                TypeScriptTypes::of($operation['output'], 0),
            );
        }

        return implode("\n", $written);
    }

    /**
     * @param list<array{capability: string, path: string, method: string, name: string,
     *     input: array<string, mixed>|bool, output: array<string, mixed>|bool, query: bool}> $operations
     */
    private function client(array $operations): string
    {
        $methods = [];

        foreach ($operations as $operation) {
            $methods[] = sprintf(
                <<<'TS'
                    /** %s */
                    async %s(input: %sInput, request: CoreRequest = {}): Promise<%sOutput> {
                        return this.transport.call<%sOutput>({
                            capability: '%s',
                            path: '%s',
                            method: '%s',
                            query: %s,
                            input,
                            request,
                        });
                    }
                TS,
                $operation['capability'],
                self::methodName($operation['name']),
                $operation['name'],
                $operation['name'],
                $operation['name'],
                $operation['capability'],
                $operation['path'],
                $operation['method'],
                $operation['query'] ? 'true' : 'false',
            );
        }

        return "/**\n * Every capability this Core registers, one method each.\n */\n"
            . "export class CoreClient {\n"
            . "    constructor(private readonly transport: CoreTransport) {}\n\n"
            . implode("\n\n", $methods)
            . "\n}\n";
    }

    /**
     * The method that runs each capability, by its exact key.
     *
     * A method name is the key with its punctuation folded away, so two keys that differ
     * only in it share a name, and a caller that holds a key cannot recover the method
     * from it without risking the wrong capability. The map is the one place that says
     * which method belongs to which key, and a caller refuses a key it does not list.
     *
     * @param list<array{capability: string, path: string, method: string, name: string,
     *     input: array<string, mixed>|bool, output: array<string, mixed>|bool, query: bool}> $operations
     */
    private function methodMap(array $operations): string
    {
        $entries = array_map(
            static fn (array $operation): string => sprintf(
                "    '%s': '%s',",
                $operation['capability'],
                self::methodName($operation['name']),
            ),
            $operations,
        );

        return "/**\n * The method that runs each capability, by its exact key. A key cannot be recovered"
            . " from a method name,\n * because the name is the key with its punctuation folded away.\n */\n"
            . "export const CAPABILITY_METHODS = {\n"
            . implode("\n", $entries)
            . "\n} as const satisfies Record<string, keyof CoreClient>;\n";
    }

    /**
     * The capability key an operation runs, taken from its summary rather than invented,
     * so the client names what the document names.
     *
     * @param array<string, mixed> $operation
     */
    private static function capabilityOf(array $operation): string
    {
        $summary = JsonValue::text($operation['summary'] ?? null);
        $key = trim(str_replace('Invoke', '', $summary));

        return $key === '' ? JsonValue::text($operation['operationId'] ?? null) : $key;
    }

    /**
     * The name the types of one operation are written under: its operationId in the case
     * TypeScript writes a type in.
     *
     * @param array<string, mixed> $operation
     */
    private static function nameOf(array $operation): string
    {
        $id = JsonValue::text($operation['operationId'] ?? null);

        return implode('', array_map(
            static fn (string $part): string => ucfirst($part),
            array_filter(explode('_', $id), static fn (string $part): bool => $part !== ''),
        ));
    }

    /**
     * The method name a caller calls: the same name, starting lower case, which is how
     * TypeScript writes a method.
     */
    private static function methodName(string $name): string
    {
        return lcfirst($name);
    }

    /**
     * The input schema of an operation: the request body for a write, and the query
     * parameters gathered into one object for a read.
     *
     * @param array<string, mixed> $operation
     * @return array<string, mixed>|bool
     */
    private function inputOf(array $operation): array|bool
    {
        $body = JsonValue::at($operation, 'requestBody', 'content', 'application/json', 'schema');

        if (is_array($body)) {
            return JsonValue::map($body);
        }

        if (is_bool($body)) {
            return $body;
        }

        $parameters = $operation['parameters'] ?? [];
        $properties = [];
        $required = [];

        foreach (is_array($parameters) ? $parameters : [] as $parameter) {
            if (!is_array($parameter) || !is_string($parameter['name'] ?? null)) {
                continue;
            }

            $properties[$parameter['name']] = $parameter['schema'] ?? [];

            if (($parameter['required'] ?? false) === true) {
                $required[] = $parameter['name'];
            }
        }

        return ['type' => 'object', 'properties' => $properties, 'required' => $required];
    }

    /**
     * What an operation answers: the schema of its success response, resolved through the
     * components the document keeps it in.
     *
     * @param array<string, mixed> $operation
     * @return array<string, mixed>|bool
     */
    private function outputOf(array $operation): array|bool
    {
        $response = JsonValue::at($operation, 'responses', '200');
        $reference = JsonValue::at($response, '$ref');

        if (is_string($reference)) {
            $response = $this->resolve($reference);
        }

        $schema = JsonValue::at($response, 'content', 'application/json', 'schema');

        if (is_array($schema)) {
            return JsonValue::map($schema);
        }

        return is_bool($schema) ? $schema : [];
    }

    /**
     * One component of this document, by the reference that names it.
     *
     * @return array<string, mixed>
     */
    private function resolve(string $reference): array
    {
        $path = explode('/', ltrim($reference, '#/'));

        return JsonValue::map(JsonValue::at($this->document, ...$path));
    }
}
