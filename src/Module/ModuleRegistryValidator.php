<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use JOOservices\Core\Capability\Registry\CapabilityRegistry;

/**
 * Validates what was collected, after collecting has finished. Each accepted module is
 * added to the claim ledger before the next is judged, so two modules claiming the same
 * table or capability meet the collision rule in registration order.
 */
final readonly class ModuleRegistryValidator
{
    public function __construct(
        private CapabilityRegistry $capabilities,
        private string $coreVersion,
        private ClaimLedger $claims,
    ) {
    }

    /**
     * @return list<ModuleManifest>
     */
    public function validate(ModuleRegistry $registry): array
    {
        $claims = $this->claims;
        $accepted = [];

        foreach ($registry->all() as $registration) {
            $validator = new ManifestValidator($this->capabilities, $this->coreVersion, $claims);
            $manifest = $validator->boot($registration->manifestFile);

            if ($manifest->key !== $registration->key) {
                throw new ManifestException(
                    sprintf('Module "%s" registered a manifest whose key is "%s".', $registration->key, $manifest->key),
                    ManifestException::CODE_MALFORMED,
                );
            }

            $claims = $claims->withModule($manifest);
            $accepted[] = $manifest;
        }

        return $accepted;
    }
}
