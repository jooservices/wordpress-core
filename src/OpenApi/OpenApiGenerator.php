<?php

declare(strict_types=1);

namespace JOOservices\Core\OpenApi;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Schema\Exception\SchemaException;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use RuntimeException;
use stdClass;

/**
 * Builds the OpenAPI 3.1 document that describes every REST-exposed capability.
 *
 * Nothing is written per operation. The document is derived from the registry's
 * contracts, the schema files each contract references, and the error catalogue:
 * the three inputs that already declare a capability's shape and behaviour.
 *
 * @phpstan-type MediaType array{schema: stdClass|array<string, mixed>}
 * @phpstan-type Content array<string, MediaType>
 * @phpstan-type ResponseObject array{description: string, content: Content}
 * @phpstan-type ReferenceObject array{'$ref': string}
 * @phpstan-type RequestBody array{required: bool, content: Content}
 * @phpstan-type Operation array{
 *     operationId: string,
 *     summary: string,
 *     requestBody: RequestBody,
 *     responses: array<int, ReferenceObject>,
 * }
 * @phpstan-type PathItem array{post: Operation}
 * @phpstan-type Components array{
 *     schemas: array<string, array<string, mixed>>,
 *     responses: array<string, ResponseObject>,
 * }
 * @phpstan-type Document array{
 *     openapi: string,
 *     info: array{title: string, version: string},
 *     paths: array<string, PathItem>,
 *     components: Components,
 * }
 */
final class OpenApiGenerator
{
    public const OPENAPI_VERSION = '3.1.0';

    private const TITLE = 'JOOservices Core REST API';

    private const VERSION = '1.0.0';

    /** @var array<string, array{code: string, title: string, status: int, detail: string}> */
    private array $catalogue;

    /**
     * @param list<array{code: string, title: string, status: int, detail: string}> $catalogueEntries
     */
    public function __construct(
        private SchemaLoader $loader,
        private string $schemaDirectory,
        array $catalogueEntries,
    ) {
        $this->catalogue = [];

        foreach ($catalogueEntries as $entry) {
            $this->catalogue[$entry['code']] = $entry;
        }
    }

    /**
     * @param list<CapabilityContract> $contracts
     * @return Document
     */
    public function generate(array $contracts): array
    {
        $rest = $this->restContracts($contracts);

        return [
            'openapi' => self::OPENAPI_VERSION,
            'info' => [
                'title' => self::TITLE,
                'version' => self::VERSION,
            ],
            'paths' => $this->paths($rest),
            'components' => [
                'schemas' => $this->componentSchemas(),
                'responses' => $this->componentResponses($rest),
            ],
        ];
    }

    /**
     * The document as the JSON the contract file holds. An empty `paths` must be an
     * object, not the list an empty PHP array would become.
     *
     * @param Document $document
     */
    public static function encode(array $document): string
    {
        $encodable = $document;

        if ($document['paths'] === []) {
            $encodable['paths'] = new stdClass();
        }

        return json_encode(
            $encodable,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ) . "\n";
    }

    public static function path(CapabilityKey $key): string
    {
        return sprintf('/joos/v1/%s/v%d', $key->name, $key->version);
    }

    public static function operationId(CapabilityKey $key): string
    {
        return sprintf('%s_v%d', self::identifier($key->name), $key->version);
    }

    /**
     * @param list<CapabilityContract> $contracts
     * @return list<CapabilityContract>
     */
    private function restContracts(array $contracts): array
    {
        $rest = [];

        foreach ($contracts as $contract) {
            if ($contract->exposure->rest) {
                $rest[] = $contract;
            }
        }

        return $rest;
    }

    /**
     * @param list<CapabilityContract> $contracts
     * @return array<string, PathItem>
     */
    private function paths(array $contracts): array
    {
        $paths = [];

        foreach ($contracts as $contract) {
            $paths[self::path($contract->key)] = [
                'post' => $this->operation($contract),
            ];
        }

        return $paths;
    }

    /**
     * @return Operation
     */
    private function operation(CapabilityContract $contract): array
    {
        $key = $contract->key->toString();

        return [
            'operationId' => self::operationId($contract->key),
            'summary' => sprintf('Invoke %s', $key),
            'requestBody' => [
                'required' => true,
                'content' => [
                    'application/json' => [
                        'schema' => $this->schema($contract->inputSchema->fileName, $key),
                    ],
                ],
            ],
            'responses' => $this->operationResponses($contract),
        ];
    }

    /**
     * @return array<int, ReferenceObject>
     */
    private function operationResponses(CapabilityContract $contract): array
    {
        $responses = [
            '200' => ['$ref' => '#/components/responses/' . self::operationId($contract->key)],
        ];

        foreach (array_keys($this->errorStatuses()) as $status) {
            $responses[$status] = [
                '$ref' => '#/components/responses/' . $this->errorResponseName($status),
            ];
        }

        return $responses;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function componentSchemas(): array
    {
        return [
            'Problem' => [
                'type' => 'object',
                'required' => ['type', 'title', 'status', 'detail', 'instance', 'code'],
                'properties' => [
                    'type' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'status' => ['type' => 'integer'],
                    'detail' => ['type' => 'string'],
                    'instance' => ['type' => 'string'],
                    'code' => ['type' => 'string'],
                    'errors' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/FieldError'],
                    ],
                ],
            ],
            'FieldError' => [
                'type' => 'object',
                'required' => ['path', 'code', 'message'],
                'properties' => [
                    'path' => ['type' => 'string'],
                    'code' => ['type' => 'string'],
                    'message' => ['type' => 'string'],
                ],
            ],
        ];
    }

    /**
     * @param list<CapabilityContract> $contracts
     * @return array<string, ResponseObject>
     */
    private function componentResponses(array $contracts): array
    {
        $responses = [];

        foreach ($contracts as $contract) {
            $responses[self::operationId($contract->key)] = $this->successResponse($contract);
        }

        foreach ($this->errorStatuses() as $status => $codes) {
            $responses[$this->errorResponseName($status)] = $this->errorResponse($codes);
        }

        return $responses;
    }

    /**
     * @return ResponseObject
     */
    private function successResponse(CapabilityContract $contract): array
    {
        $key = $contract->key->toString();

        return [
            'description' => sprintf('Successful invocation of %s', $key),
            'content' => [
                'application/json' => [
                    'schema' => $this->schema($contract->outputSchema->fileName, $key),
                ],
            ],
        ];
    }

    /**
     * @param list<string> $codes
     * @return ResponseObject
     */
    private function errorResponse(array $codes): array
    {
        $titles = [];

        foreach ($codes as $code) {
            $titles[] = $this->catalogue[$code]['title'];
        }

        return [
            'description' => implode('; ', $titles),
            'content' => [
                'application/problem+json' => [
                    'schema' => $this->errorSchema($codes),
                ],
            ],
        ];
    }

    /**
     * @param list<string> $codes
     * @return array<string, mixed>
     */
    private function errorSchema(array $codes): array
    {
        return [
            'allOf' => [
                ['$ref' => '#/components/schemas/Problem'],
                [
                    'type' => 'object',
                    'properties' => [
                        'code' => ['enum' => $codes],
                    ],
                ],
            ],
        ];
    }

    /**
     * The catalogue codes grouped by HTTP status, both ascending, so the error
     * responses of an operation land on distinct status keys in a stable order.
     *
     * @return array<int, list<string>>
     */
    private function errorStatuses(): array
    {
        $statuses = [];

        foreach ($this->catalogue as $entry) {
            $statuses[$entry['status']][] = $entry['code'];
        }

        ksort($statuses);

        foreach ($statuses as $status => $codes) {
            sort($codes);
            $statuses[$status] = $codes;
        }

        return $statuses;
    }

    private function errorResponseName(int $status): string
    {
        return 'Error' . $status;
    }

    private function schema(string $fileName, string $key): stdClass
    {
        try {
            $this->loader->load($fileName);
        } catch (SchemaException $exception) {
            throw new RuntimeException(
                sprintf('Capability "%s" references a schema that cannot be loaded: %s', $key, $fileName),
                0,
                $exception,
            );
        }

        $contents = @file_get_contents($this->schemaDirectory . '/' . $fileName);

        if ($contents === false) {
            throw new RuntimeException(
                sprintf('Capability "%s" references a schema that cannot be read: %s', $key, $fileName),
            );
        }

        $decoded = json_decode($contents, false);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException(
                sprintf('Capability "%s" references a schema that is not valid JSON: %s', $key, $fileName),
            );
        }

        if (!$decoded instanceof stdClass) {
            throw new RuntimeException(
                sprintf('Capability "%s" references a schema that is not a JSON object: %s', $key, $fileName),
            );
        }

        return $decoded;
    }

    private static function identifier(string $name): string
    {
        return str_replace(['.', '-'], '_', $name);
    }
}
