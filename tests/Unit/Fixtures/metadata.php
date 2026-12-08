<?php

declare(strict_types=1);

/**
 * Stands in for the WordPress metadata API. update_metadata unslashes its key and
 * value, as WordPress does, and answers false both for a refused write and for a
 * value that is already stored. An integer answer is a key that was added.
 */

if (!class_exists('WP_Post', false)) {
    class WP_Post
    {
    }
}

if (!class_exists('WP_Term', false)) {
    class WP_Term
    {
    }
}

if (!class_exists('WP_User', false)) {
    class WP_User
    {
    }
}

if (!class_exists('WP_Comment', false)) {
    class WP_Comment
    {
    }
}

/**
 * Several meta rows under one key, which get_metadata answers as a list. A plain
 * value is the one-row case.
 */
final class JoosMetaRows
{
    /**
     * @param list<mixed> $values
     */
    public function __construct(public array $values)
    {
    }
}

function joos_meta_has_object(string $type, int $id): bool
{
    $objects = $GLOBALS['joos_meta_objects'] ?? [];

    if (!is_array($objects) || !isset($objects[$type]) || !is_array($objects[$type])) {
        return false;
    }

    return isset($objects[$type][$id]);
}

function get_post(int $postId): ?WP_Post
{
    return joos_meta_has_object('post', $postId) ? new WP_Post() : null;
}

function get_term(int $termId): ?WP_Term
{
    return joos_meta_has_object('term', $termId) ? new WP_Term() : null;
}

function get_userdata(int $userId): WP_User|false
{
    return joos_meta_has_object('user', $userId) ? new WP_User() : false;
}

function get_comment(int $commentId): ?WP_Comment
{
    return joos_meta_has_object('comment', $commentId) ? new WP_Comment() : null;
}

function wp_slash(mixed $value): mixed
{
    if (is_array($value)) {
        $slashed = [];

        foreach ($value as $key => $item) {
            $slashed[$key] = wp_slash($item);
        }

        return $slashed;
    }

    return is_string($value) ? addslashes($value) : $value;
}

function wp_unslash(mixed $value): mixed
{
    if (is_array($value)) {
        $unslashed = [];

        foreach ($value as $key => $item) {
            $unslashed[$key] = wp_unslash($item);
        }

        return $unslashed;
    }

    return is_string($value) ? stripslashes($value) : $value;
}

/**
 * @return array<string, array<int, array<string, mixed>>>
 */
function joos_meta_store(): array
{
    $stored = $GLOBALS['joos_meta'] ?? [];
    $store = [];

    if (!is_array($stored)) {
        return [];
    }

    foreach ($stored as $type => $objects) {
        if (!is_string($type) || !is_array($objects)) {
            continue;
        }

        $byObject = [];

        foreach ($objects as $id => $values) {
            if (!is_int($id) || !is_array($values)) {
                continue;
            }

            $byKey = [];

            foreach ($values as $key => $value) {
                if (is_string($key)) {
                    $byKey[$key] = $value;
                }
            }

            $byObject[$id] = $byKey;
        }

        $store[$type] = $byObject;
    }

    return $store;
}

function metadata_exists(string $metaType, int $objectId, string $metaKey): bool
{
    $values = joos_meta_store()[$metaType][$objectId] ?? null;

    return is_array($values) && array_key_exists($metaKey, $values);
}

/**
 * The rows one stored value stands for. A plain value is one row, which is how the
 * write path stores a value; a wrapper stands for several rows, which a test creates
 * to model a key written more than once.
 *
 * @return list<mixed>
 */
function joos_meta_rows(mixed $value): array
{
    return $value instanceof JoosMetaRows ? $value->values : [$value];
}

function get_metadata(string $metaType, int $objectId, string $metaKey = '', bool $single = false): mixed
{
    $reads = $GLOBALS['joos_meta_reads'] ?? 0;
    $GLOBALS['joos_meta_reads'] = is_int($reads) ? $reads + 1 : 1;

    if (($GLOBALS['joos_meta_unreadable'] ?? false) === true) {
        return false;
    }

    $values = joos_meta_store()[$metaType][$objectId] ?? null;

    if (!is_array($values)) {
        return $single ? '' : [];
    }

    // No key means every key, which WordPress answers as key => rows. That is the
    // shape the list reads to find the keys an object holds.
    if ($metaKey === '') {
        $all = [];

        foreach ($values as $key => $value) {
            $all[$key] = joos_meta_rows($value);
        }

        return $all;
    }

    if (!array_key_exists($metaKey, $values)) {
        return $single ? '' : [];
    }

    $rows = joos_meta_rows($values[$metaKey]);

    return $single ? (array_key_exists(0, $rows) ? $rows[0] : '') : $rows;
}

/**
 * @return array<string, mixed>
 */
function get_registered_meta_keys(string $objectType, string $objectSubtype = ''): array
{
    $registered = $GLOBALS['joos_meta_registered'] ?? [];
    $bySubtype = is_array($registered) ? ($registered[$objectType] ?? []) : [];
    $keys = is_array($bySubtype) ? ($bySubtype[$objectSubtype] ?? []) : [];
    $answer = [];

    foreach (is_array($keys) ? $keys : [] as $key => $definition) {
        if (is_string($key)) {
            $answer[$key] = $definition;
        }
    }

    return $answer;
}

function get_object_subtype(string $objectType, int $objectId): string
{
    $subtypes = $GLOBALS['joos_meta_subtypes'] ?? [];
    $byObject = is_array($subtypes) ? ($subtypes[$objectType] ?? []) : [];
    $subtype = is_array($byObject) ? ($byObject[$objectId] ?? '') : '';

    return is_string($subtype) ? $subtype : '';
}

function is_protected_meta(string $metaKey, string $metaType = ''): bool
{
    $forced = $GLOBALS['joos_meta_protected'] ?? [];

    if (is_array($forced) && in_array($metaKey, $forced, true)) {
        return true;
    }

    // An underscore is what WordPress itself treats as protected, for every object
    // type. The type is part of the signature a site filter also receives.
    return str_starts_with($metaKey, '_') && $metaType !== "\0";
}

/**
 * @param mixed $prevValue WordPress updates every row for the key when this is omitted.
 */
function update_metadata(
    string $metaType,
    int $objectId,
    string $metaKey,
    mixed $metaValue,
    mixed $prevValue = '',
): int|bool {
    $unslashedKey = wp_unslash($metaKey);
    $key = is_string($unslashedKey) ? $unslashedKey : $metaKey;
    $value = wp_unslash($metaValue);

    $calls = $GLOBALS['joos_meta_updates'] ?? [];
    $calls = is_array($calls) ? $calls : [];
    $calls[] = [$metaType, $objectId, $key, $value];
    $GLOBALS['joos_meta_updates'] = $calls;

    $refused = $GLOBALS['joos_meta_refuse'] ?? [];

    if (is_array($refused) && in_array($key, $refused, true)) {
        return false;
    }

    $exists = metadata_exists($metaType, $objectId, $key);
    $current = get_metadata($metaType, $objectId, $key, true);

    // A stated previous value that is not the stored one is a write WordPress skips.
    if ($exists && $prevValue !== '' && $current !== $prevValue) {
        return false;
    }

    if ($exists && $current === $value) {
        return false;
    }

    $stored = joos_meta_store();
    $objects = $stored[$metaType] ?? [];
    $values = $objects[$objectId] ?? [];
    $values[$key] = $value;
    $objects[$objectId] = $values;
    $stored[$metaType] = $objects;
    $GLOBALS['joos_meta'] = $stored;

    return $exists ? true : 42;
}

function delete_metadata(
    string $metaType,
    int $objectId,
    string $metaKey,
    mixed $metaValue = '',
    bool $deleteAll = false,
): bool {
    $unslashedKey = wp_unslash($metaKey);
    $key = is_string($unslashedKey) ? $unslashedKey : $metaKey;

    $calls = $GLOBALS['joos_meta_deletes'] ?? [];
    $calls = is_array($calls) ? $calls : [];
    $calls[] = [$metaType, $objectId, $key, $metaValue, $deleteAll];
    $GLOBALS['joos_meta_deletes'] = $calls;

    $refused = $GLOBALS['joos_meta_delete_refuse'] ?? [];

    if (is_array($refused) && in_array($key, $refused, true)) {
        return false;
    }

    $stored = joos_meta_store();
    $objects = $stored[$metaType] ?? [];
    $values = $objects[$objectId] ?? [];

    if (!array_key_exists($key, $values)) {
        return false;
    }

    // WordPress treats null, an empty string and false as no value, so any other
    // target keeps only the rows that do not match. Loose comparison stands in for
    // its SQL match.
    if ($deleteAll || $metaValue === '' || $metaValue === null || $metaValue === false) {
        unset($values[$key]);
    } else {
        $unslashedValue = wp_unslash($metaValue);
        $remaining = [];
        $removed = false;

        foreach (joos_meta_rows($values[$key]) as $row) {
            if (!$removed && $row == $unslashedValue) {
                $removed = true;
                continue;
            }

            $remaining[] = $row;
        }

        if (!$removed) {
            return false;
        }

        if ($remaining === []) {
            unset($values[$key]);
        } else {
            $values[$key] = new JoosMetaRows($remaining);
        }
    }

    $objects[$objectId] = $values;
    $stored[$metaType] = $objects;
    $GLOBALS['joos_meta'] = $stored;

    return true;
}
