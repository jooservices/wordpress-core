<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

/**
 * One module whose boot failed, as the admin screen and Site Health both report it.
 * The name, the version and the message stay together so the two surfaces cannot drift.
 */
final readonly class FailedModule
{
    public function __construct(
        public string $module,
        public string $version,
        public string $message,
    ) {
    }
}
