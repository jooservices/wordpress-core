<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Module\ModuleRegistrar;
use JOOservices\Core\Module\RegistrationOrder;
use PHPUnit\Framework\TestCase;

final class RegistrationOrderTest extends TestCase
{
    public function testTheBootOrderIsTheOrderTheModulesRegisteredIn(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', '/billing.json');
        $registrar->register('shipping', '/shipping.json');

        $ordered = (new RegistrationOrder())->order($registrar->close());

        self::assertSame(['billing', 'shipping'], array_map(
            static fn ($registration): string => $registration->key,
            $ordered,
        ));
    }
}
