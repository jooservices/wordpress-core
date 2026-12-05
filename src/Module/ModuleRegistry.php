<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

/**
 * The modules collected on the register_modules hook, as they stood when it closed.
 *
 * Read-only is structural, not a flag: this type has no method that adds, every
 * property is readonly, and the lists it returns are copies. The only thing that
 * could add is ModuleRegistrar, which refuses once it has produced a registry.
 */
final readonly class ModuleRegistry
{
    /**
     * @param array<string, ModuleRegistration> $registrations by module key, in registration order
     */
    public function __construct(private array $registrations)
    {
    }

    public function has(string $key): bool
    {
        return isset($this->registrations[$key]);
    }

    /**
     * @return list<ModuleRegistration>
     */
    public function all(): array
    {
        return array_values($this->registrations);
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_map(strval(...), array_keys($this->registrations));
    }

    public function count(): int
    {
        return count($this->registrations);
    }
}
