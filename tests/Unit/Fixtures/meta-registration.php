<?php

declare(strict_types=1);

/**
 * Stands in for WordPress's own meta registration. It is a file of its own, required by
 * every suite that needs it, so the one declaration is the one every test runs against.
 */

if (!function_exists('register_meta')) {
    /**
     * Stands in for WordPress's own registration: it records the key so
     * get_registered_meta_keys answers with it, exactly as WordPress would.
     *
     * @param array<string, mixed> $arguments
     */
    function register_meta(string $objectType, string $metaKey, array $arguments = []): bool
    {
        if (($GLOBALS['joos_meta_registration_refuses'] ?? false) === true) {
            return false;
        }

        $registered = $GLOBALS['joos_meta_registered'] ?? [];
        $registered = is_array($registered) ? $registered : [];
        $subtype = is_string($arguments['object_subtype'] ?? null) ? $arguments['object_subtype'] : '';
        $forType = is_array($registered[$objectType] ?? null) ? $registered[$objectType] : [];
        $forSubtype = is_array($forType[$subtype] ?? null) ? $forType[$subtype] : [];
        $forSubtype[$metaKey] = $arguments;
        $forType[$subtype] = $forSubtype;
        $registered[$objectType] = $forType;
        $GLOBALS['joos_meta_registered'] = $registered;

        return true;
    }

    /**
     * @return array<string, mixed> the keys registered for that object type and subtype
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
}
