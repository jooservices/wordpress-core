<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Meta;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaReader;
use JOOservices\Core\Meta\MetaWriter;

/**
 * Writes meta through update_metadata, which is the WordPress write path.
 *
 * update_metadata answers false both for a write it refused and for a value that
 * was already stored, and it answers the new meta id, an integer, when it adds a
 * key. The two false cases are told apart by what was stored before the write. The
 * key and the value are slashed first, because WordPress unslashes them on the way
 * in and a backslash would otherwise disappear. The reader checks that the object
 * exists, so a missing object is not found and update_metadata is never called.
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
}
