<?php

declare(strict_types=1);

namespace JOOservices\Core\OpenApi;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Schema\Exception\SchemaException;
use JOOservices\Core\Capability\Schema\SchemaLoader;

/**
 * The drift gate: every REST-exposed capability must keep the three things that
 * describe it in step — its schema files, a test that names it, and its operation
 * entry in the generated contract. A capability that loses any of the three fails
 * the gate, and the failure names the capability.
 */
final class DriftGate
{
    public function __construct(
        private SchemaLoader $loader,
        private string $testsDirectory,
        private string $openApiFile,
    ) {
    }

    /**
     * @param list<CapabilityContract> $contracts
     * @return list<string>
     */
    public function failures(array $contracts): array
    {
        $failures = [];
        $operationIds = $this->operationIds();

        foreach ($contracts as $contract) {
            if (!$contract->exposure->rest) {
                continue;
            }

            $key = $contract->key->toString();

            $failures = array_merge(
                $failures,
                $this->schemaFailures($contract),
                $this->testFailure($contract),
                $this->entryFailure($contract, $operationIds),
            );
        }

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function schemaFailures(CapabilityContract $contract): array
    {
        $key = $contract->key->toString();
        $failures = [];

        $schemas = ['input' => $contract->inputSchema->fileName, 'output' => $contract->outputSchema->fileName];

        foreach ($schemas as $kind => $fileName) {
            try {
                $this->loader->load($fileName);
            } catch (SchemaException) {
                $failures[] = sprintf(
                    'Capability "%s" is missing its %s schema "%s".',
                    $key,
                    $kind,
                    $fileName,
                );
            }
        }

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function testFailure(CapabilityContract $contract): array
    {
        $key = $contract->key->toString();

        if ($this->hasTest($key)) {
            return [];
        }

        return [sprintf('Capability "%s" has no test.', $key)];
    }

    /**
     * @param list<string> $operationIds
     * @return list<string>
     */
    private function entryFailure(CapabilityContract $contract, array $operationIds): array
    {
        $key = $contract->key->toString();

        if (in_array(OpenApiGenerator::operationId($contract->key), $operationIds, true)) {
            return [];
        }

        return [sprintf('Capability "%s" has no OpenAPI entry.', $key)];
    }

    private function hasTest(string $key): bool
    {
        foreach ($this->phpFiles($this->testsDirectory) as $file) {
            $contents = @file_get_contents($file);

            if ($contents !== false && str_contains($contents, $key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function operationIds(): array
    {
        $contents = @file_get_contents($this->openApiFile);

        if ($contents === false) {
            return [];
        }

        $decoded = json_decode($contents, true);

        if (!is_array($decoded) || !is_array($decoded['paths'] ?? null)) {
            return [];
        }

        $ids = [];

        // Every method, not post alone: a capability without side effects is described
        // under get, and reading one method would report an entry that is there as
        // missing, which is the opposite of what this gate is for.
        foreach ($decoded['paths'] as $pathItem) {
            foreach (is_array($pathItem) ? $pathItem : [] as $operation) {
                if (is_array($operation) && is_string($operation['operationId'] ?? null)) {
                    $ids[] = $operation['operationId'];
                }
            }
        }

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $directory): array
    {
        $found = [];
        $items = @scandir($directory);

        foreach ($items === false ? [] : $items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . '/' . $item;

            if (is_dir($path)) {
                $found = array_merge($found, $this->phpFiles($path));
                continue;
            }

            if (str_ends_with($path, '.php')) {
                $found[] = $path;
            }
        }

        return $found;
    }
}
