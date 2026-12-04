<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress;

final class Root
{
    public function run(): void
    {
        wp_insert_post([]);
    }
}
