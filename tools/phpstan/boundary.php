<?php

/**
 * The WordPress boundary rule, packaged on its own so the conformance kit can include
 * this one file: `includes: - tools/phpstan/boundary.php`.
 *
 * WordPress symbols are allowed only inside the allowed namespace below. This is a PHP
 * configuration file rather than NEON because the rule class has to be loadable while
 * PHPStan builds its container, which happens before any bootstrap file runs, and the
 * Composer autoloader does not cover tools/.
 */

declare(strict_types=1);

require_once __DIR__ . '/WordPressSymbolOutsideAdapterRule.php';

return [
    'parameters' => [
        'scanFiles' => [__DIR__ . '/WordPressSymbolOutsideAdapterRule.php'],
    ],
    'services' => [
        [
            'class' => JOOservices\Core\Tools\PHPStan\WordPressSymbolOutsideAdapterRule::class,
            'arguments' => [
                'allowedNamespace' => 'JOOservices\Core\Adapter\WordPress',
                // The plugin bootstrap is the WordPress entry point: WordPress loads
                // it and it must hook itself in, so it is the one file outside the
                // adapter that may name a WordPress symbol. It stays short and is
                // read in full at every review.
                'allowedFiles' => [__DIR__ . '/../../jooservices-core.php'],
            ],
            'tags' => ['phpstan.rules.rule'],
        ],
    ],
];
