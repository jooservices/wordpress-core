<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

use JOOservices\Core\Error\ProblemException;

/**
 * The object, key and value a meta capability was asked about.
 *
 * Both handlers parse through here, so a shape the schema would have refused is
 * one fault rather than two. An unknown object type is that fault: the schema is
 * what rejects it for a caller, and this refuses it again when a handler is
 * dispatched without validation, so the adapter is never asked.
 */
final readonly class MetaTarget
{
    private function __construct(
        public string $objectType,
        public int $objectId,
        public string $key,
        public mixed $value,
    ) {
    }

    /**
     * Builds the target the handler may act on. Anything the schema would have
     * rejected is an internal fault, because the capability was dispatched without
     * the validation that is supposed to stand in front of it.
     */
    public static function from(mixed $input, bool $requireValue): self
    {
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $objectType = $input['object_type'] ?? null;

        if (!is_string($objectType) || !in_array($objectType, MetaCapabilities::OBJECT_TYPES, true)) {
            throw new ProblemException('joos.internal');
        }

        $key = $input['key'] ?? null;

        if (!is_string($key) || $key === '') {
            throw new ProblemException('joos.internal');
        }

        // A JSON null is a real value. Only a missing member means the caller never
        // said what to store, which the schema would already have rejected.
        if ($requireValue && !array_key_exists('value', $input)) {
            throw new ProblemException('joos.internal');
        }

        return new self(
            $objectType,
            self::objectId($input['object_id'] ?? null),
            $key,
            $requireValue ? $input['value'] : null,
        );
    }

    /**
     * Accepts the integer a JSON body carries and the digits a query string carries.
     * Eighteen digits is the longest unsigned value that always fits a signed 64-bit
     * PHP integer, which is what the schema allows a digit string to be.
     */
    private static function objectId(mixed $objectId): int
    {
        if (is_int($objectId) && $objectId > 0) {
            return $objectId;
        }

        if (is_string($objectId) && preg_match('/\A[1-9][0-9]*\z/', $objectId) === 1) {
            return (int) $objectId;
        }

        throw new ProblemException('joos.internal');
    }
}
