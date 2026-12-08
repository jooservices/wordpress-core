<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Meta\MetaKeyDeclaration;
use JOOservices\Core\Meta\MetaKeyRegistrar;
use JOOservices\Core\Meta\MetaKeySchemas;
use JOOservices\Core\Schedule\DeclaredIntervals;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use Throwable;

/**
 * Boots modules without letting one failure take the rest of the site down.
 *
 * A module already recorded as failed at the version that is installed is skipped.
 * Anything else is booted, and a throw is stored against that module instead of
 * escaping, so Core and every later module still boot.
 */
final class SafeModuleBoot
{
    public const ACTIVE = 'active';

    public const FAILED = 'failed';

    public function __construct(
        private readonly ModuleStateRepository $states,
        private readonly CapabilityRegistry $capabilities,
        private readonly string $coreVersion,
        private readonly ?MetaKeySchemas $metaKeys = null,
        private readonly ?MetaKeyRegistrar $metaRegistrar = null,
        private readonly ?SchemaValidator $values = null,
        private readonly ?DeclaredIntervals $intervals = null,
    ) {
    }

    /**
     * @param list<ModuleRegistration> $modules the boot order, already decided
     */
    public function boot(array $modules): void
    {
        $claims = ClaimLedger::core();

        foreach ($modules as $module) {
            $claims = $this->bootOne($module, $claims);
        }
    }

    private function bootOne(ModuleRegistration $module, ClaimLedger $claims): ClaimLedger
    {
        $validator = new ManifestValidator($this->capabilities, $this->coreVersion, $claims, $this->values);

        try {
            $version = $validator->version($module->manifestFile);
        } catch (Throwable $failure) {
            if (!$this->failedAt($module->key, '')) {
                $this->recordFailure($module->key, '', $failure);
            }

            return $claims;
        }

        if ($this->failedAt($module->key, $version)) {
            return $claims;
        }

        try {
            $manifest = $validator->boot($module->manifestFile);

            if ($manifest->key !== $module->key) {
                throw new ManifestException(
                    sprintf(
                        'Module "%s" registered a manifest whose key is "%s".',
                        $module->key,
                        $manifest->key,
                    ),
                    ManifestException::CODE_MALFORMED,
                );
            }

            $this->start($module);
            $this->registerMeta($manifest);
            $this->states->save($module->key, self::ACTIVE, $manifest->version, '');
        } catch (Throwable $failure) {
            $this->recordFailure($module->key, $version, $failure);

            return $claims;
        }

        // A module's cron intervals are kept only once its manifest has been accepted,
        // so a refused module cannot leave a schedule behind on the site.
        foreach ($manifest->schedules as $schedule) {
            $this->intervals?->add($schedule);
        }

        return $claims->withModule($manifest);
    }

    /**
     * Registers the module's declared meta keys for validation and with the platform.
     *
     * The two registrations happen together so a key is never validated but unregistered,
     * or the reverse. A throw here is caught as the module failing, because a key it
     * declared but could not register is a fault of that module, not of a later caller.
     */
    private function registerMeta(ModuleManifest $manifest): void
    {
        if ($this->metaKeys === null || $this->metaRegistrar === null) {
            // A host that holds neither registry declares no meta of its own either, so
            // there is nothing to record. The modules still boot: a missing registry
            // must not quietly stop a site's modules from starting.
            return;
        }

        foreach ($manifest->meta as $declaration) {
            $this->metaKeys->register($declaration);
            $this->metaRegistrar->register($declaration);
        }
    }

    /**
     * A module with no boot of its own is still accepted: the manifest was enough.
     */
    private function start(ModuleRegistration $module): void
    {
        if ($module->boot === null) {
            return;
        }

        ($module->boot)();
    }

    private function failedAt(string $module, string $version): bool
    {
        $recorded = $this->states->find($module);

        if ($recorded === null) {
            return false;
        }

        return ($recorded['state'] ?? null) === self::FAILED
            && ($recorded['version'] ?? null) === $version;
    }

    /**
     * The site stays up even when the failure itself cannot be written down.
     */
    private function recordFailure(string $module, string $version, Throwable $failure): void
    {
        try {
            $this->states->save($module, self::FAILED, $version, $failure->getMessage());
        } catch (Throwable) {
            // Losing the row is still better than taking the site down with it.
        }
    }
}
