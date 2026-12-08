<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use Closure;

/**
 * What a module hands over when it registers: the key it claims, where its
 * joos-module.json lives, and the boot it wants run once the manifest is accepted.
 * The boot travels with the registration because that is all the later boot step has.
 * The manifest is read later, by the validator, so collecting stays cheap and a
 * duplicate key is known before any file is opened.
 */
final readonly class ModuleRegistration
{
    public function __construct(
        public string $key,
        public string $manifestFile,
        public ?Closure $boot = null,
    ) {
    }
}
