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
        public bool $hasValue,
    ) {
    }

    /**
     * The object without a key, for a capability that asks about the object as a
     * whole. The key is empty and there is no value, because neither was asked for.
     */
    public static function object(mixed $input): self
    {
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $objectType = $input['object_type'] ?? null;

        if (!is_string($objectType) || !in_array($objectType, MetaCapabilities::OBJECT_TYPES, true)) {
            throw new ProblemException('joos.internal');
        }

        return new self(
            $objectType,
            self::objectId($input['object_id'] ?? null),
            '',
            null,
            false,
        );
    }

    /**
     * Builds the target the handler may act on. Anything the schema would have
     * rejected is an internal fault, because the capability was dispatched without
     * the validation that is supposed to stand in front of it.
     *
     * A set requires the value member. A delete accepts one when it is there, because
     * an omitted value means the whole key and a present value means the narrower
     * target. WordPress treats null, an empty string and false as no value, so those
     * cannot name one row and a delete refuses them rather than removing the key.
     */
    public static function from(mixed $input, bool $requireValue, bool $acceptValue = false): self
    {
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $object = self::object($input);
        $key = $input['key'] ?? null;

        if (!is_string($key) || $key === '') {
            throw new ProblemException('joos.internal');
        }

        $hasValue = array_key_exists('value', $input);

        // A JSON null is a real value. Only a missing member means the caller never
        // said what to store or remove, which the schema would already have rejected.
        if ($requireValue && !$hasValue) {
            throw new ProblemException('joos.internal');
        }

        // delete_metadata reads these three as "no target" and would remove every
        // row under the key. The schema refuses them for a caller; this keeps a
        // handler dispatched without validation from turning one into a wider delete.
        if ($acceptValue && $hasValue && !self::targetable($input['value'])) {
            throw new ProblemException('joos.internal');
        }

        // A read ignores a value the schema would have refused as an extra member; a
        // set requires one and a delete accepts one as the narrower target.
        $usesValue = $hasValue && ($requireValue || $acceptValue);

        return new self(
            $object->objectType,
            $object->objectId,
            $key,
            $usesValue ? $input['value'] : null,
            $usesValue,
        );
    }

    /**
     * Whether WordPress can match this value as one row. Its delete SQL treats null,
     * an empty string and false as no value at all, so each of those would remove the
     * whole key instead of the rows holding it.
     */
    private static function targetable(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== false;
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
