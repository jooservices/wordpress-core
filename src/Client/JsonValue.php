<?php

declare(strict_types=1);

namespace JOOservices\Core\Client;

/**
 * The few readings a generator needs from a decoded JSON document.
 *
 * Every step of a decoded document is mixed: a member may be absent, hold a scalar where
 * a map belongs, or hold a map whose names JSON wrote as numbers. These three readings
 * answer what the document actually holds, so nothing downstream asserts a shape it has
 * not checked and nothing casts a value into a shape the document never had.
 */
final readonly class JsonValue
{
    /**
     * The value at a path of nested members, or null as soon as a step is missing or the
     * value at it is not a map. A path longer than the document is deep is therefore
     * answered as nothing instead of being followed into a scalar.
     */
    public static function at(mixed $value, string ...$steps): mixed
    {
        foreach ($steps as $step) {
            if (!is_array($value) || !array_key_exists($step, $value)) {
                return null;
            }

            $value = $value[$step];
        }

        return $value;
    }

    /**
     * A value read as a map of named members, and an empty map for anything that is not
     * one. A decoded JSON array has integer keys, which are read as the names they are.
     *
     * @return array<string, mixed>
     */
    public static function map(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $map = [];

        foreach ($value as $name => $member) {
            $map[(string) $name] = $member;
        }

        return $map;
    }

    /**
     * A value read as text, or the given fallback when the document holds anything else
     * there. Nothing is cast: a number where a title belongs is a defect of the document,
     * and writing "0" for it would hide that.
     */
    public static function text(mixed $value, string $fallback = ''): string
    {
        return is_string($value) ? $value : $fallback;
    }
}
