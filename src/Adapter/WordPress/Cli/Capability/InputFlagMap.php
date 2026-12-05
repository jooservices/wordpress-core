<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cli\Capability;

use InvalidArgumentException;
use Opis\JsonSchema\Schema;
use stdClass;

/**
 * The command flags of one input schema.
 *
 * A required property is a required flag. A token is parsed into the JSON type the
 * property declares only when the token is a literal of that type; anything else is
 * passed on unchanged, so a type mismatch reaches the validation stage instead of
 * being rejected here. A nested object is one flag whose value is JSON, which keeps
 * the object boundary the schema validates. How that maps, including a nested object,
 * is described in docs/wp-cli-exposure.md.
 */
final class InputFlagMap
{
    private const FLAG_NAME = '/\A[A-Za-z_][A-Za-z0-9_-]*\z/';

    private const INTEGER = '/\A-?(?:0|[1-9][0-9]*)\z/';

    private const NUMBER = '/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?\z/';

    /** @var list<string> */
    private const TYPED = ['string', 'integer', 'number', 'boolean', 'object', 'array', 'null'];

    /**
     * @param list<array{name: string, required: bool, kind: string}> $flags
     */
    private function __construct(private readonly array $flags)
    {
    }

    public static function fromSchema(Schema $schema): self
    {
        $data = $schema->info()->data();

        if (!$data instanceof stdClass) {
            return new self([]);
        }

        $document = get_object_vars($data);
        $requiredNames = self::requiredNames($document);
        $flags = self::propertyFlags($document, $requiredNames);

        foreach ($requiredNames as $name) {
            if (self::indexOf($flags, $name) !== null) {
                continue;
            }

            $flags[] = self::flag($name, null, true);
        }

        return new self($flags);
    }

    /**
     * @param array<mixed> $document
     * @return list<string>
     */
    private static function requiredNames(array $document): array
    {
        $required = $document['required'] ?? null;

        if (!is_array($required)) {
            return [];
        }

        $names = [];

        foreach ($required as $name) {
            $names[] = trim(
                (string) json_encode($name, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                '"',
            );
        }

        return $names;
    }

    /**
     * @param array<mixed> $document
     * @param list<string> $requiredNames
     * @return list<array{name: string, required: bool, kind: string}>
     */
    private static function propertyFlags(array $document, array $requiredNames): array
    {
        $properties = $document['properties'] ?? null;

        if (!is_object($properties)) {
            return [];
        }

        $flags = [];

        foreach (get_object_vars($properties) as $name => $property) {
            $flagName = (string) $name;
            $flags[] = self::flag($flagName, $property, in_array($flagName, $requiredNames, true));
        }

        return $flags;
    }

    public function synopsis(): string
    {
        $parts = [];

        foreach ($this->flags as $flag) {
            $token = '--' . $flag['name'] . '=<' . $flag['name'] . '>';
            $parts[] = $flag['required'] ? $token : '[' . $token . ']';
        }

        $parts[] = '[--format=<format>]';

        return implode(' ', $parts);
    }

    /**
     * @param array<string, mixed> $assocArgs
     * @return array<string, mixed>
     */
    public function payload(array $assocArgs): array
    {
        $payload = [];
        $known = [];

        foreach ($this->flags as $flag) {
            $known[$flag['name']] = true;

            if (!array_key_exists($flag['name'], $assocArgs)) {
                continue;
            }

            $payload[$flag['name']] = $this->parse($flag['kind'], $assocArgs[$flag['name']]);
        }

        foreach ($assocArgs as $name => $value) {
            if (isset($known[$name])) {
                continue;
            }

            $payload[$name] = $value;
        }

        return $payload;
    }

    /**
     * @param list<array{name: string, required: bool, kind: string}> $flags
     */
    private static function indexOf(array $flags, string $name): ?int
    {
        foreach ($flags as $index => $flag) {
            if ($flag['name'] === $name) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return array{name: string, required: bool, kind: string}
     */
    private static function flag(string $name, mixed $property, bool $required): array
    {
        self::assertFlagName($name);

        return [
            'name' => $name,
            'required' => $required,
            'kind' => self::kind($property),
        ];
    }

    private static function assertFlagName(string $name): void
    {
        if ($name === 'format') {
            throw new InvalidArgumentException(
                'The flag --format is reserved for command output. Rename the input property "format".',
            );
        }

        if (preg_match(self::FLAG_NAME, $name) !== 1) {
            throw new InvalidArgumentException(
                'The input property "' . $name . '" cannot be a command flag.',
            );
        }
    }

    private static function kind(mixed $property): string
    {
        if (!$property instanceof stdClass) {
            return 'json';
        }

        if (!property_exists($property, 'type') || !is_string($property->type)) {
            return 'json';
        }

        if (!in_array($property->type, self::TYPED, true)) {
            return 'json';
        }

        return $property->type;
    }

    private function parse(string $kind, mixed $value): mixed
    {
        return match ($kind) {
            'integer' => self::integer($value),
            'number' => self::number($value),
            'boolean' => self::boolean($value),
            'null' => $value === 'null' ? null : $value,
            'string' => $value,
            default => self::jsonValue($value),
        };
    }

    private static function integer(mixed $value): mixed
    {
        if (is_int($value)) {
            return $value;
        }

        if (!is_string($value) || preg_match(self::INTEGER, $value) !== 1) {
            return $value;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($parsed) ? $parsed : $value;
    }

    private static function number(mixed $value): mixed
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (!is_string($value) || preg_match(self::NUMBER, $value) !== 1) {
            return $value;
        }

        if (preg_match('/[.eE]/', $value) !== 1) {
            $parsed = filter_var($value, FILTER_VALIDATE_INT);

            return is_int($parsed) ? $parsed : (float) $value;
        }

        return (float) $value;
    }

    private static function boolean(mixed $value): mixed
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 'true') {
            return true;
        }

        if ($value === 'false') {
            return false;
        }

        return $value;
    }

    private static function jsonValue(mixed $value): mixed
    {
        if (!is_string($value) || !json_validate($value)) {
            return $value;
        }

        return self::normalize(json_decode($value, false, 512, JSON_THROW_ON_ERROR));
    }

    /**
     * An empty JSON object has to stay an object. An empty PHP array is a JSON array,
     * and the validation stage would then reject an object property for the wrong type.
     */
    private static function normalize(mixed $value): mixed
    {
        if (is_object($value)) {
            $normalized = [];

            foreach (get_object_vars($value) as $key => $item) {
                $normalized[(string) $key] = self::normalize($item);
            }

            return $normalized === [] ? $value : $normalized;
        }

        if (is_array($value)) {
            $normalized = [];

            foreach ($value as $key => $item) {
                $normalized[$key] = self::normalize($item);
            }

            return $normalized;
        }

        return $value;
    }
}
