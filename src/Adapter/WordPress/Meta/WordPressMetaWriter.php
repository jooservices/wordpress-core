<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Meta;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaReader;
use JOOservices\Core\Meta\MetaWriter;

/**
 * Writes meta through update_metadata and delete_metadata, the WordPress write paths.
 *
 * update_metadata answers false both for a write it refused and for a value that
 * was already stored, and it answers the new meta id, an integer, when it adds a
 * key. The two false cases are told apart by what was stored before the write.
 * delete_metadata answers false for a key or value it did not find, and for a delete
 * it refused; the two are told apart by what the object held before the call. The
 * key and the value are slashed first, because WordPress unslashes them on the way
 * in and a backslash would otherwise disappear. The reader checks that the object
 * exists, so a missing object is not found and neither function is called.
 */
final readonly class WordPressMetaWriter implements MetaWriter
{
    /**
     * The existence check lives on the reader, so this writer cannot store meta for
     * an id that has no object and the two cannot disagree about what exists.
     */
    public function __construct(private MetaReader $reader)
    {
    }

    public function write(string $objectType, int $objectId, string $key, mixed $value): bool
    {
        $before = $this->reader->read($objectType, $objectId, $key);
        $stored = \update_metadata($objectType, $objectId, \wp_slash($key), \wp_slash($value));

        if ($stored !== false) {
            return true;
        }

        if ($before === $value) {
            return false;
        }

        throw new ProblemException('joos.meta.not_written');
    }

    public function delete(string $objectType, int $objectId, string $key, mixed $value, bool $hasValue): bool
    {
        $this->reader->requireExists($objectType, $objectId);

        // delete_metadata treats null, an empty string and false as no value and
        // would remove the whole key. The handler's schema refuses them; refusing
        // here too keeps a direct adapter call from widening the delete.
        if ($hasValue && ($value === null || $value === '' || $value === false)) {
            throw new ProblemException('joos.internal');
        }

        if (!\metadata_exists($objectType, $objectId, $key)) {
            return false;
        }

        if ($hasValue && !$this->holds($objectType, $objectId, $key, $value)) {
            return false;
        }

        $deleted = \delete_metadata(
            $objectType,
            $objectId,
            \wp_slash($key),
            $hasValue ? \wp_slash($value) : '',
            false,
        );

        if ($deleted) {
            return true;
        }

        throw new ProblemException('joos.meta.not_deleted');
    }

    /**
     * Whether one of the key's rows holds the value WordPress would match. The
     * comparison is loose because WordPress compares the serialized value in SQL,
     * and a number stored as text comes back to PHP as that text.
     */
    private function holds(string $objectType, int $objectId, string $key, mixed $value): bool
    {
        $values = \get_metadata($objectType, $objectId, $key, false);

        if (!is_array($values)) {
            return false;
        }

        foreach ($values as $stored) {
            if ($stored == $value) {
                return true;
            }
        }

        return false;
    }
}
