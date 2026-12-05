<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Registry;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Registry\UnresolvableCapabilityHandlerException;
use JOOservices\Core\Capability\Registry\UnknownCapabilityException;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\Fixtures\StaticCapabilityHandler;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

final class CapabilityHandlerResolutionTest extends TestCase
{
    public function testRegistryResolvesTheTypedHandlerReferenceFromTheSuppliedContainer(): void
    {
        $container = $this->container(StaticCapabilityHandler::class, StaticCapabilityHandler::class, [[]]);
        $contract = $this->contract(StaticCapabilityHandler::class);
        $registry = new CapabilityRegistry();

        $registry->register($contract, $container);

        self::assertSame($contract, $registry->resolve($contract->key));
        self::assertSame($container->get(StaticCapabilityHandler::class), $registry->resolveHandler($contract));
    }

    public function testRegistryRefusesAnUnresolvableHandlerAndNamesTheHandlerAndKey(): void
    {
        $reference = 'missing.capability.handler';
        $contract = $this->contract($reference);

        try {
            (new CapabilityRegistry())->register($contract, new RuntimeContainer([]));
        } catch (UnresolvableCapabilityHandlerException $failure) {
            self::assertStringContainsString($reference, $failure->getMessage());
            self::assertStringContainsString($contract->key->toString(), $failure->getMessage());

            return;
        }

        self::fail('A capability whose handler cannot be resolved must be refused at registration.');
    }

    public function testRegistryRefusesAResolvedServiceThatDoesNotImplementTheHandlerInterface(): void
    {
        $contract = $this->contract(stdClass::class);

        try {
            (new CapabilityRegistry())->register(
                $contract,
                $this->container(stdClass::class, stdClass::class),
            );
        } catch (UnresolvableCapabilityHandlerException $failure) {
            self::assertStringContainsString(stdClass::class, $failure->getMessage());
            self::assertStringContainsString($contract->key->toString(), $failure->getMessage());

            return;
        }

        self::fail('A service that is not a capability handler must be refused at registration.');
    }

    public function testResolvingAHandlerForAnUnregisteredCapabilityUsesTheUnknownCapabilityException(): void
    {
        $contract = $this->contract(StaticCapabilityHandler::class);

        try {
            (new CapabilityRegistry())->resolveHandler($contract);
        } catch (UnknownCapabilityException $failure) {
            self::assertSame('joos.capability.unknown', $failure->errorCode());

            return;
        }

        self::fail('A handler cannot be resolved for a capability that was not registered.');
    }

    public function testRegistryNamesTheHandlerWhenTheContainerThrowsWhileResolvingIt(): void
    {
        $contract = $this->contract('broken.handler');
        $container = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new RuntimeException('container detail');
            }

            public function has(string $id): bool
            {
                return true;
            }
        };

        try {
            (new CapabilityRegistry())->register($contract, $container);
        } catch (UnresolvableCapabilityHandlerException $failure) {
            self::assertStringContainsString('broken.handler', $failure->getMessage());
            self::assertStringContainsString($contract->key->toString(), $failure->getMessage());
            self::assertInstanceOf(RuntimeException::class, $failure->getPrevious());

            return;
        }

        self::fail('A handler whose container resolution throws must be refused during registration.');
    }

    /** @param list<array<mixed>|bool|float|int|string|null|\JOOservices\Core\Container\ServiceReference> $arguments */
    private function container(string $id, string $class, array $arguments = []): RuntimeContainer
    {
        return new RuntimeContainer([new ServiceDefinition($id, $class, $arguments)]);
    }

    private function contract(string $handler): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString('report.read@v1'),
            new CapabilityHandlerReference($handler),
            new SchemaReference('report/input.json'),
            new SchemaReference('report/output.json'),
            new PolicyRequirement('public'),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(false, new AbilityExposure(false, false), false),
        );
    }
}
