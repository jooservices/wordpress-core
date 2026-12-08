<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Meta;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaKey;
use JOOservices\Core\Meta\MetaReader;

/**
 * Reads meta through the WordPress metadata API of the site that is current now.
 *
 * A missing key answers null, which get_metadata does not: it answers an empty
 * string both for a missing key and for a stored empty string. The object is
 * checked first, so a missing object is not found rather than an empty value,
 * and nothing here writes.
 */
final readonly class WordPressMetaReader implements MetaReader
{
    public function read(string $objectType, int $objectId, string $key): mixed
    {
        $this->requireExists($objectType, $objectId);
        $value = \get_metadata($objectType, $objectId, $key, true);

        // False is what get_metadata answers for an id it considers invalid, not a
        // stored value. The object was just found, so this is the same outcome.
        if ($value === false) {
            throw new ProblemException('joos.not_found');
        }

        if ($value === '' && !\metadata_exists($objectType, $objectId, $key)) {
            return null;
        }

        return $value;
    }

    public function keys(string $objectType, int $objectId): array
    {
        $this->requireExists($objectType, $objectId);
        $stored = \get_metadata($objectType, $objectId);

        // False is what get_metadata answers for an id it considers invalid, not an
        // object with no meta. The object was just found, so this is the same outcome.
        if (!is_array($stored)) {
            throw new ProblemException('joos.not_found');
        }

        $registered = array_fill_keys(array_keys(\get_registered_meta_keys($objectType)), true);
        $subtype = \get_object_subtype($objectType, $objectId);

        // A key can be registered for every object of the type or for this subtype
        // alone, and WordPress keeps the two in separate buckets.
        if ($subtype !== '') {
            foreach (array_keys(\get_registered_meta_keys($objectType, $subtype)) as $key) {
                $registered[$key] = true;
            }
        }

        $keys = [];

        foreach (array_keys($stored) as $key) {
            $key = (string) $key;
            $keys[] = new MetaKey(
                $key,
                isset($registered[$key]),
                \is_protected_meta($key, $objectType),
            );
        }

        return $keys;
    }

    public function requireExists(string $objectType, int $objectId): void
    {
        if ($this->exists($objectType, $objectId)) {
            return;
        }

        throw new ProblemException('joos.not_found');
    }

    public function isProtected(string $objectType, string $key): bool
    {
        return \is_protected_meta($key, $objectType);
    }

    /**
     * WordPress will store meta for an id that has no object. The capability must
     * not, so each type is asked with the getter that answers its object. A type
     * outside the four is a fault rather than a table name passed through.
     */
    private function exists(string $objectType, int $objectId): bool
    {
        return match ($objectType) {
            'post' => \get_post($objectId) instanceof \WP_Post,
            'term' => \get_term($objectId) instanceof \WP_Term,
            'user' => \get_userdata($objectId) instanceof \WP_User,
            'comment' => \get_comment($objectId) instanceof \WP_Comment,
            default => throw new ProblemException('joos.internal'),
        };
    }
}
