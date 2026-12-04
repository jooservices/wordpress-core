<?php

declare(strict_types=1);

namespace JOOservices\Core\Application;

use Vendor\Thing\WP_Thing;
use WP_Error as Failure;
use WP_Post;

final class Violations extends \WP_Query
{
    public function run(WP_Post $post): void
    {
        wp_insert_post([]);
        \wp_mail('a', 'b', 'c');
        $debug = WP_DEBUG;
        $failure = new Failure();
        $thing = new WP_Thing();
        $ok = new \ArrayObject();
        $clean = \strtolower('X');
        global $wp_version;
        unset($post, $debug, $failure, $thing, $ok, $clean, $wp_version);
    }
}
