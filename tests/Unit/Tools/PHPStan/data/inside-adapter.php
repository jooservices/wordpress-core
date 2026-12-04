<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Content;

use WP_Post;

final class Gateway
{
    public function run(WP_Post $post): void
    {
        wp_insert_post([]);
        unset($post);
    }
}
