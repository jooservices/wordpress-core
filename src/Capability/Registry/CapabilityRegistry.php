<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Registry;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use Psr\Container\ContainerInterface;
use Throwable;

final class CapabilityRegistry
{
    /** @var array<string, CapabilityContract> */
    private array $contracts = [];

    /** @var array<string, ContainerInterface> */
    private array $handlerContainers = [];

    public function register(CapabilityContract $contract, ContainerInterface $handlers): void
    {
        $key = $contract->key->toString();

        if (isset($this->contracts[$key])) {
            throw new DuplicateCapabilityException($contract->key);
        }

        $this->resolveHandlerFrom($contract, $handlers);
        $this->contracts[$key] = $contract;
        $this->handlerContainers[$key] = $handlers;
    }

    public function resolve(CapabilityKey $key): CapabilityContract
    {
        $versionedKey = $key->toString();

        if (!isset($this->contracts[$versionedKey])) {
            throw new UnknownCapabilityException($key);
        }

        return $this->contracts[$versionedKey];
    }

    /**
     * Every registered contract, in the order it was registered.
     *
     * This is what lets a transport generate itself from the registry instead of each
     * capability carrying route code. It is read-only on purpose: the array is returned
     * by value and the contracts are immutable, so a caller can walk them and cannot add,
     * remove or replace one.
     *
     * @return list<CapabilityContract>
     */
    public function contracts(): array
    {
        return array_values($this->contracts);
    }

    public function resolveHandler(CapabilityContract $contract): CapabilityHandler
    {
        $key = $contract->key->toString();

        if (!isset($this->handlerContainers[$key])) {
            throw new UnknownCapabilityException($contract->key);
        }

        return $this->resolveHandlerFrom($contract, $this->handlerContainers[$key]);
    }

    private function resolveHandlerFrom(
        CapabilityContract $contract,
        ContainerInterface $handlers,
    ): CapabilityHandler {
        $serviceId = $contract->handler->serviceId;

        try {
            if (!$handlers->has($serviceId)) {
                throw new UnresolvableCapabilityHandlerException($serviceId, $contract->key);
            }

            $handler = $handlers->get($serviceId);
        } catch (Throwable $failure) {
            if ($failure instanceof UnresolvableCapabilityHandlerException) {
                throw $failure;
            }

            throw new UnresolvableCapabilityHandlerException($serviceId, $contract->key, $failure);
        }

        if (!$handler instanceof CapabilityHandler) {
            throw new UnresolvableCapabilityHandlerException($serviceId, $contract->key);
        }

        return $handler;
    }
}
