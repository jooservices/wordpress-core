<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress {
    function allowed(): void
    {
        wp_insert_post([]);
    }
}

namespace JOOservices\Core\Port {
    function forbidden(): void
    {
        wp_insert_post([]);
    }
}
