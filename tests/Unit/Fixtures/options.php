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
