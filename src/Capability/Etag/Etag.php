<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Etag;

use stdClass;

/**
 * A strong ETag derived from the represented state and nothing else.
 *
 * It is a pure function of the state, so the same state gives the same value in every
 * request and every process: no object id, no request timestamp and no randomness are
 * allowed into it. Two copies of the same state that differ only in the order their
 * members were assembled are still the same state, so the members are ordered before
 * they are hashed.
 */
final class Etag
{
    /**
     * The strong ETag for a state: the state's canonical encoding, hashed and quoted.
     */
    public static function fromState(mixed $state): string
    {
        return '"' . hash('sha256', self::encode(self::normalize($state))) . '"';
    }

    /**
     * The state with every object member ordered, so two copies built in a different
     * order hash the same.
     */
    private static function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            return self::normalizeArray($value);
        }

        if ($value instanceof stdClass) {
            return self::normalizeObject($value);
        }

        return $value;
    }

    /**
     * A list keeps its order; an associative array is ordered by member name.
     *
     * @param array<mixed> $value
     * @return array<mixed>
     */
    private static function normalizeArray(array $value): array
    {
        $isList = array_is_list($value);
        $ordered = [];
        $index = 0;

        foreach ($value as $key => $member) {
            $ordered[$isList ? $index : $key] = self::normalize($member);
            ++$index;
        }

        if (!$isList) {
            ksort($ordered, SORT_STRING);
        }

        return $ordered;
    }

    /**
     * A plain object becomes its ordered members, so one read as a list in one process
     * and as an object in another still hashes the same.
     */
    private static function normalizeObject(stdClass $value): stdClass
    {
        $ordered = [];

        foreach (get_object_vars($value) as $key => $member) {
            $ordered[$key] = self::normalize($member);
        }

        ksort($ordered, SORT_STRING);

        return (object) $ordered;
    }

    private static function encode(mixed $value): string
    {
        return json_encode(
            $value,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }
}
