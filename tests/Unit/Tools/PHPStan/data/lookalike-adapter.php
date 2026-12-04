<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPressish;

final class Lookalike
{
    public function run(): void
    {
        wp_insert_post([]);
    }
}
