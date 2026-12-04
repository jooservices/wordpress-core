<?php

declare(strict_types=1);

namespace JOOservices\Core\Domain\Sample;

function reach(): string
{
    add_action('init', 'noop');
    $value = get_option('blogname');
    $allowed = current_user_can('manage_options');
    $clean = sanitize_text_field((string) $value);
    $failed = is_wp_error($clean);

    return strtolower($clean) . strlen($clean) . ($allowed ? '1' : '0') . ($failed ? '1' : '0');
}
