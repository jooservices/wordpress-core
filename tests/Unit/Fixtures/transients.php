<?php

declare(strict_types=1);

/**
 * Stands in for the WordPress transient API. A transient's value lives in an array
 * keyed by name, and each entry also carries when it expires, because get_transient
 * answers false for a value whose lifetime has passed exactly as it does for a value
 * that was never set. set_transient answers false for a refused write, and
 * delete_transient answers false when there is nothing to remove.
 */

/**
 * @return array<string, array{value: mixed, expires_at: int|null}>
 */
function joos_transient_store(): array
{
    $stored = $GLOBALS['joos_transients'] ?? [];
    $store = [];

    if (!is_array($stored)) {
        return [];
    }

    foreach ($stored as $key => $entry) {
        if (!is_string($key) || !is_array($entry)) {
            continue;
        }

        $value = array_key_exists('value', $entry) ? $entry['value'] : null;
        $expiresAt = $entry['expires_at'] ?? null;
        $expiresAt = is_int($expiresAt) ? $expiresAt : null;

        $store[$key] = ['value' => $value, 'expires_at' => $expiresAt];
    }

    return $store;
}

function get_transient(string $transient): mixed
{
    $entry = joos_transient_store()[$transient] ?? null;

    if (!is_array($entry)) {
        return false;
    }

    $expiresAt = $entry['expires_at'] ?? null;

    if (is_int($expiresAt) && $expiresAt <= time()) {
        $stored = $GLOBALS['joos_transients'];

        if (is_array($stored)) {
            unset($stored[$transient]);
            $GLOBALS['joos_transients'] = $stored;
        }

        return false;
    }

    return $entry['value'];
}

function set_transient(string $transient, mixed $value, int $expiration = 0): bool
{
    $calls = $GLOBALS['joos_transient_writes'] ?? [];
    $calls = is_array($calls) ? $calls : [];
    $calls[] = [$transient, $value, $expiration];
    $GLOBALS['joos_transient_writes'] = $calls;

    $refused = $GLOBALS['joos_transient_refuse'] ?? [];

    if (is_array($refused) && in_array($transient, $refused, true)) {
        return false;
    }

    $store = joos_transient_store();
    $store[$transient] = [
        'value' => $value,
        'expires_at' => $expiration > 0 ? time() + $expiration : null,
    ];
    $GLOBALS['joos_transients'] = $store;

    return true;
}

function delete_transient(string $transient): bool
{
    $calls = $GLOBALS['joos_transient_deletes'] ?? [];
    $calls = is_array($calls) ? $calls : [];
    $calls[] = $transient;
    $GLOBALS['joos_transient_deletes'] = $calls;

    $refused = $GLOBALS['joos_transient_refuse'] ?? [];

    if (is_array($refused) && in_array($transient, $refused, true)) {
        return false;
    }

    $store = joos_transient_store();

    if (!array_key_exists($transient, $store)) {
        return false;
    }

    unset($store[$transient]);
    $GLOBALS['joos_transients'] = $store;

    return true;
}
