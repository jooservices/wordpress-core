<?php

declare(strict_types=1);

namespace JOOservices\Core\Client;

use stdClass;

/**
 * One JSON Schema, written as the TypeScript type that describes the same values.
 *
 * Only what the contract actually uses is translated: objects with named members, lists,
 * the four scalar types, a member of several types, and a value no schema constrains.
 * Anything else is written as "unknown" rather than guessed at, because a type that
 * claims more than the schema says would let a client send what Core refuses.
 */
final readonly class TypeScriptTypes
{
    private const INDENT = '    ';

    /**
     * @param array<string, mixed>|stdClass|bool $schema
     */
    public static function of(array|stdClass|bool $schema, int $depth = 1): string
    {
        // A boolean schema says everything or nothing is allowed; neither describes a
        // shape, so a caller is told it is on its own with the value.
        if (is_bool($schema)) {
            return 'unknown';
        }

        $members = JsonValue::map(is_array($schema) ? $schema : (array) $schema);
        $type = $members['type'] ?? null;

        // A member of several types is each of them with the rest of its schema, so a list
        // that may also be null keeps what it holds and an object that may also be a
        // boolean keeps its shape. A bare type name for each would drop the items and the
        // properties, and a caller could not use what was left after checking for null.
        if (is_array($type)) {
            return implode(' | ', array_map(
                static fn (mixed $one): string => is_string($one)
                    ? self::of([...$members, 'type' => $one], $depth)
                    : 'unknown',
                $type,
            ));
        }

        return match ($type) {
            'object' => self::object($members, $depth),
            'array' => self::list($members, $depth),
            'string', 'integer', 'number', 'boolean', 'null' => self::scalar((string) $type),
            // A schema that names no type constrains nothing about the kind of value,
            // which is exactly what unknown means in TypeScript.
            default => 'unknown',
        };
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function object(array $schema, int $depth): string
    {
        $properties = $schema['properties'] ?? null;
        $properties = is_array($properties) ? $properties : (array) ($properties ?? []);
        $required = $schema['required'] ?? [];
        $required = is_array($required) ? $required : [];

        if ($properties === []) {
            return self::openObject($schema, $depth);
        }

        $pad = str_repeat(self::INDENT, $depth);
        $lines = [];

        foreach ($properties as $name => $property) {
            $optional = in_array((string) $name, $required, true) ? '' : '?';
            $lines[] = $pad . self::INDENT . self::member((string) $name) . $optional . ': '
                . self::of(self::asSchema($property), $depth + 1) . ';';
        }

        return "{\n" . implode("\n", $lines) . "\n" . $pad . '}';
    }

    /**
     * An object with no named members: whatever additionalProperties says it may hold,
     * which for a map of values is the shape a caller indexes by name.
     *
     * @param array<string, mixed> $schema
     */
    private static function openObject(array $schema, int $depth): string
    {
        $additional = $schema['additionalProperties'] ?? null;

        if ($additional === false) {
            return 'Record<string, never>';
        }

        $value = $additional === null || $additional === true
            ? 'unknown'
            : self::of(self::asSchema($additional), $depth);

        return 'Record<string, ' . $value . '>';
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function list(array $schema, int $depth): string
    {
        $items = $schema['items'] ?? null;

        if ($items === null) {
            return 'unknown[]';
        }

        $written = self::of(self::asSchema($items), $depth);

        // A member type written over several lines is parenthesised, so the brackets
        // belong to the list and not to the last member of the object inside it.
        return str_contains($written, "\n") ? '(' . $written . ')[]' : $written . '[]';
    }

    private static function scalar(string $type): string
    {
        return match ($type) {
            'string' => 'string',
            'integer', 'number' => 'number',
            'boolean' => 'boolean',
            'null' => 'null',
            default => 'unknown',
        };
    }

    /**
     * A member name as TypeScript writes it: bare when it is an identifier, quoted when
     * it is anything else, because a meta key or a setting name may hold a dot.
     */
    private static function member(string $name): string
    {
        return preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/', $name) === 1
            ? $name
            : "'" . str_replace("'", "\\'", $name) . "'";
    }

    /**
     * @return array<string, mixed>|stdClass|bool
     */
    private static function asSchema(mixed $schema): array|stdClass|bool
    {
        if (is_bool($schema) || $schema instanceof stdClass) {
            return $schema;
        }

        return JsonValue::map($schema);
    }
}
