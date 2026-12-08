<?php

declare(strict_types=1);

/**
 * Stands in for the WordPress options API, answering from $GLOBALS['joos_options'] and
 * returning the caller's default for a name it does not hold, as WordPress does.
 */
function get_option(string $option, mixed $default_value = false): mixed
{
    $options = $GLOBALS['joos_options'] ?? [];

    return is_array($options) && array_key_exists($option, $options) ? $options[$option] : $default_value;
}

/**
 * Stands in for update_option. It answers false both for a refused write and for a value
 * that is already stored, exactly as WordPress does, so the adapter has to tell them apart.
 */
function update_option(string $option, mixed $value): bool
{
    $refused = $GLOBALS['joos_options_refuse'] ?? [];

    if (is_array($refused) && in_array($option, $refused, true)) {
        return false;
    }

    $options = $GLOBALS['joos_options'] ?? [];
    $options = is_array($options) ? $options : [];

    if (array_key_exists($option, $options) && $options[$option] === $value) {
        return false;
    }

    $options[$option] = $value;
    $GLOBALS['joos_options'] = $options;

    return true;
}

/**
 * Stands in for delete_option. It answers false both when the name is refused and
 * when the option is not stored, exactly as a deletion WordPress did not perform.
 */
function delete_option(string $option): bool
{
    $refused = $GLOBALS['joos_options_refuse'] ?? [];

    if (is_array($refused) && in_array($option, $refused, true)) {
        return false;
    }

    $options = $GLOBALS['joos_options'] ?? [];

    if (!is_array($options) || !array_key_exists($option, $options)) {
        return false;
    }

    unset($options[$option]);
    $GLOBALS['joos_options'] = $options;

    return true;
}
