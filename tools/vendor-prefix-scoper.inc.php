<?php

/**
 * humbug/php-scoper configuration for the vendor prefixing step.
 *
 * Scopes only the runtime dependencies (opis/json-schema, opis/string and
 * opis/uri) under JOOservices\Core\Vendor. Core's own source is rewritten
 * separately by tools/vendor-prefix, so it never reaches php-scoper and the
 * WordPress symbols it uses are never touched.
 */

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

return [
    'prefix' => 'JOOservices\\Core\\Vendor',
    'output-dir' => 'build/vendor-prefixed/vendor/opis',
    'finders' => [
        Finder::create()
            ->files()
            ->in('vendor/opis')
            ->path('#^[^/]+/src/#')
            ->name('*.php'),
    ],
];
