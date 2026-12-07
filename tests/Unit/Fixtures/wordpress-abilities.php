<?php

declare(strict_types=1);

/**
 * Stand-ins for the WordPress Abilities registry. Like WordPress, the stand-in registry
 * answers null for a name it refuses.
 */

use JOOservices\Core\Tests\Unit\Fixtures\AbilitiesProbe;

class WP_Ability_Category
{
}

class WP_Ability
{
    /** @var array<string, mixed> */
    protected array $args;

    /**
     * @param array<string, mixed> $args
     */
    public function __construct(public string $name, array $args)
    {
        $this->args = $args;
    }

    /**
     * @return array<string, mixed>
     */
    public function get_meta(): array
    {
        $meta = $this->args['meta'] ?? [];
        $typed = [];

        foreach (is_array($meta) ? $meta : [] as $key => $value) {
            $typed[(string) $key] = $value;
        }

        return $typed;
    }

    public function get_meta_item(string $key, mixed $default_value = null): mixed
    {
        $meta = $this->get_meta();

        return array_key_exists($key, $meta) ? $meta[$key] : $default_value;
    }

    public function check_permissions(mixed $input = null): bool|WP_Error
    {
        $callback = $this->args['permission_callback'];
        $answer = is_callable($callback) ? $callback() : false;

        return is_bool($answer) || $answer instanceof WP_Error ? $answer : false;
    }
}

/**
 * @param array<string, mixed> $args
 */
function wp_register_ability(string $name, array $args): ?WP_Ability
{
    if (in_array($name, AbilitiesProbe::$refused, true)) {
        return null;
    }

    AbilitiesProbe::$abilities[] = ['name' => $name, 'args' => $args];
    $class = $args['ability_class'] ?? WP_Ability::class;

    return is_string($class) && is_a($class, WP_Ability::class, true)
        ? new $class($name, $args)
        : new WP_Ability($name, $args);
}

/**
 * @param array<string, mixed> $args
 */
function wp_register_ability_category(string $slug, array $args): ?WP_Ability_Category
{
    if (AbilitiesProbe::$categoryRefused) {
        return null;
    }

    AbilitiesProbe::$categories[] = ['slug' => $slug, 'args' => $args];

    return new WP_Ability_Category();
}

/**
 * The adapter asks before registering, because a name that is already there is not a
 * failure. The stub answers from what this fixture has recorded.
 */
function wp_get_ability(string $name): ?WP_Ability
{
    foreach (AbilitiesProbe::$abilities as $registered) {
        if ($registered['name'] === $name) {
            return new WP_Ability($name, $registered['args']);
        }
    }

    return null;
}

function wp_get_ability_category(string $slug): ?WP_Ability_Category
{
    foreach (AbilitiesProbe::$categories as $registered) {
        if ($registered['slug'] === $slug) {
            return new WP_Ability_Category();
        }
    }

    return null;
}

