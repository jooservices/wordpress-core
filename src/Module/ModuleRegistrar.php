<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use Closure;

/**
 * What a plugin receives on the register_modules hook, and the only thing that can add
 * a module. It is open while the hook runs; close() ends that and hands back the
 * read-only registry, after which register() throws instead of being ignored.
 */
final class ModuleRegistrar
{
    /** @var array<string, ModuleRegistration> */
    private array $registrations = [];

    private bool $closed = false;

    /**
     * @param null|callable(): void $boot run after the manifest is accepted; a throw is the module failing
     */
    public function register(string $key, string $manifestFile, ?callable $boot = null): void
    {
        if ($this->closed) {
            throw ModuleRegistryException::late($key);
        }

        if (isset($this->registrations[$key])) {
            throw ModuleRegistryException::duplicate($key, $this->registrations[$key]->manifestFile, $manifestFile);
        }

        $this->registrations[$key] = new ModuleRegistration(
            $key,
            $manifestFile,
            $boot === null ? null : Closure::fromCallable($boot),
        );
    }

    public function close(): ModuleRegistry
    {
        $this->closed = true;

        return new ModuleRegistry($this->registrations);
    }
}
