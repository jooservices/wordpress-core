<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use JOOservices\Core\Capability\Registry\CapabilityRegistry;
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
        $validator = new ManifestValidator($this->capabilities, $this->coreVersion, $claims);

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
