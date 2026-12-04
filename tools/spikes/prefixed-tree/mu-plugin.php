<?php

declare(strict_types=1);

/**
 * Records, for one HTTP request, whether the prefixed Core kernel booted and which PHP answered.
 * Installed only on the disposable spike site. It does not load Core; class_exists() does not autoload.
 */

add_action(
    'shutdown',
    static function (): void {
        $booted = false;

        if (class_exists(\JOOservices\Core\Kernel\Kernel::class, false)) {
            $booted = \JOOservices\Core\Kernel\Kernel::booted();
        }

        file_put_contents(
            '/tmp/joos-prefixed-http-boot',
            json_encode([
                'kernel' => $booted ? 'booted' : 'not-booted',
                'php' => PHP_VERSION,
                'sapi' => PHP_SAPI,
            ]),
        );
    },
);
