<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Meta\MetaKeyDeclaration;
use JOOservices\Core\Meta\MetaKeyRegistrar;

/**
 * Keeps the declarations it was handed, so a test can say which keys a boot registered
 * and in what order, without a WordPress in the way.
 */
final class RecordingMetaKeyRegistrar implements MetaKeyRegistrar
{
    /** @var list<MetaKeyDeclaration> */
    public array $registered = [];

    public function register(MetaKeyDeclaration $declaration): void
    {
        $this->registered[] = $declaration;
    }

    /**
     * The object type and key of everything registered, which is what most assertions
     * are about.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_map(
            static fn (MetaKeyDeclaration $declaration): string
                => $declaration->objectType . '/' . $declaration->key,
            $this->registered,
        );
    }
}
