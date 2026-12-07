<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use Error;
use JOOservices\Core\Module\ModuleRegistrar;
use JOOservices\Core\Module\ModuleRegistration;
use JOOservices\Core\Module\ModuleRegistry;
use JOOservices\Core\Module\ModuleRegistryException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

final class ModuleRegistrarTest extends TestCase
{
    public function testModulesAreCollectedInTheOrderTheyRegistered(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', '/plugins/billing/joos-module.json');
        $registrar->register('shipping', '/plugins/shipping/joos-module.json');

        $registry = $registrar->close();

        self::assertSame(['billing', 'shipping'], $registry->keys());
        self::assertSame(2, $registry->count());
        self::assertTrue($registry->has('billing'));
        self::assertFalse($registry->has('invoicing'));
        self::assertEquals(
            [
                new ModuleRegistration('billing', '/plugins/billing/joos-module.json'),
                new ModuleRegistration('shipping', '/plugins/shipping/joos-module.json'),
            ],
            $registry->all(),
        );
    }

    public function testAModuleCanHandOverTheBootItWillBeStartedWith(): void
    {
        $ran = false;
        $registrar = new ModuleRegistrar();
        $registrar->register(
            'billing',
            '/plugins/billing/joos-module.json',
            static function () use (&$ran): void {
                $ran = true;
            },
        );

        $boot = $registrar->close()->all()[0]->boot;

        self::assertNotNull($boot);

        $boot();

        self::assertTrue($ran);
    }

    public function testTheSameKeyFromTwoPluginsIsRefusedAndTheDuplicateIsNamed(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', '/plugins/billing/joos-module.json');

        try {
            $registrar->register('billing', '/plugins/billing-fork/joos-module.json');
            self::fail('The duplicate key should have been refused.');
        } catch (ModuleRegistryException $exception) {
            self::assertSame(ModuleRegistryException::CODE_DUPLICATE, $exception->errorCode());
            self::assertSame('joos.module.duplicate', $exception->errorCode());
            self::assertSame(
                'Module "billing" is already registered from "/plugins/billing/joos-module.json"; '
                . '"/plugins/billing-fork/joos-module.json" cannot register it again.',
                $exception->getMessage(),
            );
        }
    }

    public function testARefusedDuplicateDoesNotDisturbTheFirstRegistration(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', '/plugins/billing/joos-module.json');

        try {
            $registrar->register('billing', '/plugins/other/joos-module.json');
        } catch (ModuleRegistryException) {
            // The refusal is asserted above; this test is about what is left behind.
        }

        $registry = $registrar->close();

        self::assertSame(['billing'], $registry->keys());
        self::assertSame('/plugins/billing/joos-module.json', $registry->all()[0]->manifestFile);
    }

    public function testARegistrarThatIsClosedRefusesToRegisterAnything(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', '/plugins/billing/joos-module.json');
        $registry = $registrar->close();

        try {
            $registrar->register('late', '/plugins/late/joos-module.json');
            self::fail('A closed registrar must refuse, not ignore, a late registration.');
        } catch (ModuleRegistryException $exception) {
            self::assertSame(ModuleRegistryException::CODE_CLOSED, $exception->errorCode());
            self::assertSame('joos.module.registry_closed', $exception->errorCode());
            self::assertSame(
                'The module registry is closed; "late" was registered after boot.',
                $exception->getMessage(),
            );
        }

        self::assertSame(['billing'], $registry->keys());
        self::assertFalse($registry->has('late'));
    }

    public function testClosingTwiceHandsBackTheSameModules(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', '/plugins/billing/joos-module.json');

        self::assertEquals($registrar->close(), $registrar->close());
    }

    public function testTheRegistryOffersNoWayToAddAModule(): void
    {
        $class = new ReflectionClass(ModuleRegistry::class);

        self::assertTrue($class->isFinal());
        self::assertTrue($class->isReadOnly());
        self::assertFalse($class->hasMethod('register'));
        self::assertFalse($class->hasMethod('add'));
        self::assertFalse($class->hasMethod('__set'));

        foreach ($class->getProperties() as $property) {
            self::assertTrue($property->isReadOnly(), $property->getName());
            self::assertFalse($property->isPublic(), $property->getName());
        }
    }

    public function testTheAttemptToWriteIntoTheRegistryFailsLoudly(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', '/plugins/billing/joos-module.json');
        $registry = $registrar->close();

        $property = new ReflectionProperty(ModuleRegistry::class, 'registrations');

        try {
            $property->setValue($registry, []);
            self::fail('A readonly property must not be writable after construction.');
        } catch (Error $error) {
            self::assertStringContainsString('readonly', $error->getMessage());
        }
    }

    public function testChangingTheListThatWasReadDoesNotChangeTheRegistry(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', '/plugins/billing/joos-module.json');
        $registry = $registrar->close();

        $keys = $registry->keys();
        $keys[] = 'smuggled';
        $all = $registry->all();
        $all[] = new ModuleRegistration('smuggled', '/x.json');

        self::assertSame(['billing'], $registry->keys());
        self::assertCount(1, $registry->all());
    }
}
