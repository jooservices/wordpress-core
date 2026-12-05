<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

/**
 * What a module hands over when it registers: the key it claims and where its
 * joos-module.json lives. The manifest is read later, by the validator, so
 * collecting stays cheap and a duplicate key is known before any file is opened.
 */
final readonly class ModuleRegistration
{
    public function __construct(
        public string $key,
        public string $manifestFile,
    ) {
    }
}
