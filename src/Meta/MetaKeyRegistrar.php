<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

/**
 * Registers one declared meta key with the host platform.
 *
 * Core decides what to register and keeps the schema for validation; the platform's own
 * registration call (WordPress's register_meta) lives behind this port, never in Core. A
 * key that is not registered here would still be validated but never appear as registered
 * in meta.list, which is why the boot registers and records every declaration together.
 */
interface MetaKeyRegistrar
{
    public function register(MetaKeyDeclaration $declaration): void;
}
