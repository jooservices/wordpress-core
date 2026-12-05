<?php

declare(strict_types=1);

namespace JOOservices\Core\OpenApi;

use JOOservices\Core\Capability\Contract\CapabilityContract;

/**
 * The parity gate: a capability marked for Abilities exposure must be registered
 * as an ability. Marking one without registering it is a silent failure, so the
 * gate names every capability that is marked but absent from the registration.
 */
final class ParityGate
{
    /** @var array<string, true> */
    private array $registered;

    /**
     * @param list<string> $registeredAbilities the versioned keys of the registered abilities
     */
    public function __construct(array $registeredAbilities)
    {
        $this->registered = [];

        foreach ($registeredAbilities as $key) {
            $this->registered[$key] = true;
        }
    }

    /**
     * @param list<CapabilityContract> $contracts
     * @return list<string>
     */
    public function failures(array $contracts): array
    {
        $failures = [];

        foreach ($contracts as $contract) {
            if (!$contract->exposure->abilities->enabled) {
                continue;
            }

            $key = $contract->key->toString();

            if (!isset($this->registered[$key])) {
                $failures[] = sprintf(
                    'Capability "%s" is marked for Abilities exposure but is not registered.',
                    $key,
                );
            }
        }

        return $failures;
    }
}
