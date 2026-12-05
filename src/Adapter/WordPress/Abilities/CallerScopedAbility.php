<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Abilities;

use WP_Ability;

/**
 * An ability that is listed only to a caller who may use it.
 *
 * WordPress lists every ability whose show_in_rest is true to anyone who can read, and
 * checks the permission callback only when the ability is run. The list and the single-item
 * endpoint both read show_in_rest through get_meta_item (WordPress 6.9, 7.0) or get_meta
 * (7.1), so answering false for a caller the permission callback refuses removes the ability
 * from both, with the right totals and pages, and answers 404 for the single item. The
 * decision is taken on every read, never remembered, so it follows whoever is asking now.
 */
final class CallerScopedAbility extends WP_Ability
{
    public function get_meta(): array
    {
        $meta = parent::get_meta();

        if (($meta['show_in_rest'] ?? false) === true && !$this->callerMayUse()) {
            $meta['show_in_rest'] = false;
        }

        return $meta;
    }

    public function get_meta_item(string $key, mixed $default_value = null): mixed
    {
        $meta = $this->get_meta();

        return array_key_exists($key, $meta) ? $meta[$key] : $default_value;
    }

    private function callerMayUse(): bool
    {
        return $this->check_permissions() === true;
    }
}
