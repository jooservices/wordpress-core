<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaKeyDeclaration;
use JOOservices\Core\Meta\MetaKeyRegistrar;

/**
 * A platform registrar that refuses the key it is handed, which is what the real one
 * does when WordPress will not register it.
 */
final class RefusingMetaKeyRegistrar implements MetaKeyRegistrar
{
    public function register(MetaKeyDeclaration $declaration): void
    {
        throw new ProblemException('joos.internal');
    }
}
