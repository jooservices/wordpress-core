<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Abilities;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Schema\SchemaLoader;

/**
 * Turns a contract into the argument array wp_register_ability takes. Nothing here is written
 * per capability: schemas come from the contract's references through the schema loader, the
 * annotations from its side effect and idempotency rule, show_in_rest from its exposure.
 *
 * The contract has no label or description of its own, so both are read from the schemas'
 * title and description keywords, input first, and generated from the key when neither says.
 */
final class AbilityDefinition
{
    /** What the generated description says about each side effect, by the class's value. */
    private const EFFECTS = [
        'pure' => 'It has no side effects.',
        'local_write' => 'It writes to this site.',
        'external' => 'It acts on a system outside this site.',
        'mixed' => 'It writes to this site and acts on a system outside it.',
    ];

    public function __construct(private readonly SchemaLoader $schemas)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function arguments(
        CapabilityContract $contract,
        string $category,
        callable $execute,
        callable $permission,
    ): array {
        $input = $this->document($contract->inputSchema);
        $output = $this->document($contract->outputSchema);

        return [
            'label' => self::text('title', $input, $output) ?? $contract->key->toString(),
            'description' => self::text('description', $input, $output) ?? self::describe($contract),
            'category' => $category,
            'execute_callback' => $execute,
            'permission_callback' => $permission,
            'input_schema' => $input,
            'output_schema' => $output,
            'meta' => [
                'annotations' => AbilityAnnotations::for($contract->sideEffectClass, $contract->idempotencyRule),
                // Always stated: WordPress only lists an ability whose show_in_rest is true,
                // and the contract, not a WordPress default, decides that.
                'show_in_rest' => $contract->exposure->abilities->showInRest,
            ],
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function document(SchemaReference $reference): array
    {
        $data = $this->schemas->load($reference->fileName)->info()->data();

        if (!is_object($data)) {
            throw new AbilityRegistrationException(
                sprintf('Schema "%s" is not a JSON object, which an ability schema has to be.', $reference->fileName),
            );
        }

        $document = self::fromObject($data);
        // A document that does not name itself is given the URI it was read from by the
        // loader. That URI is Core's, not part of what the capability declared.
        unset($document['$id']);

        return $document;
    }

    /**
     * A JSON property named "1" becomes the integer key 1, so the keys are not only strings.
     *
     * @return array<array-key, mixed>
     */
    private static function fromObject(object $object): array
    {
        $array = [];

        foreach (get_object_vars($object) as $name => $value) {
            $array[$name] = self::value($value);
        }

        return $array;
    }

    private static function value(mixed $value): mixed
    {
        if (is_object($value)) {
            return self::fromObject($value);
        }

        if (is_array($value)) {
            return array_map(self::value(...), $value);
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> ...$documents
     */
    private static function text(string $keyword, array ...$documents): ?string
    {
        foreach ($documents as $document) {
            $value = $document[$keyword] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    private static function describe(CapabilityContract $contract): string
    {
        return sprintf(
            'Runs the %s capability, version %d. %s',
            $contract->key->name,
            $contract->key->version,
            self::EFFECTS[$contract->sideEffectClass->value],
        );
    }
}
