<?php

declare(strict_types=1);

namespace JOOservices\Core\Status;

use JOOservices\Core\Kernel\Compat\VersionGuard;
use JOOservices\Core\Persistence\Migration\PendingMigrationReport;
use JOOservices\Core\Persistence\Migration\PendingMigrationReporter;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use stdClass;

/**
 * What Core would tell an operator about itself: one reader, two surfaces.
 *
 * wp joos core doctor and status.get@v1 both read this, so the command line and the
 * admin screen cannot disagree about whether a migration is outstanding. It composes
 * what already exists — the version guard, the migration reporter, the module states
 * and the container's own record of how it was loaded — and measures nothing of its
 * own, so there is no second answer to keep true.
 */
final readonly class StatusReader
{
    public function __construct(
        private string $coreVersion,
        private VersionGuard $guard,
        private PendingMigrationReporter $migrations,
        private ModuleStateRepository $modules,
        private ContainerState $container,
    ) {
    }

    /**
     * The whole status, as the capability answers it.
     *
     * @return array<string, mixed>
     */
    public function read(): array
    {
        $pending = [];

        foreach ($this->migrations()->owners() as $owner) {
            if ($owner->ids() === []) {
                continue;
            }

            $pending[] = ['owner' => $owner->owner(), 'ids' => $owner->ids()];
        }

        return [
            'core' => ['version' => $this->coreVersion],
            'php' => [
                'version' => $this->guard->phpVersion(),
                'minimum' => VersionGuard::MINIMUM_PHP,
                'supported' => $this->guard->phpIsSupported(),
            ],
            'wordpress' => [
                'version' => $this->guard->wordpressVersion(),
                'minimum' => VersionGuard::MINIMUM_WORDPRESS,
                'supported' => $this->guard->wordpressIsSupported(),
            ],
            'schema' => [
                'up_to_date' => $pending === [],
                'pending' => $pending,
            ],
            'container' => ['compiled' => $this->container->isCompiled()],
            'modules' => $this->moduleCounts(),
        ];
    }

    /**
     * The outstanding migrations, for the doctor command, which prints them its own
     * way. Both surfaces read this one report rather than asking twice.
     */
    public function migrations(): PendingMigrationReport
    {
        return $this->migrations->report();
    }

    /**
     * How many modules the lifecycle recorded, and how many in each state. A state the
     * lifecycle has not used does not appear: an operator reads what is there.
     *
     * @return array{total: int, states: stdClass}
     */
    private function moduleCounts(): array
    {
        $states = [];
        $rows = $this->modules->all();

        foreach ($rows as $row) {
            $state = $row['state'] ?? null;
            $state = is_string($state) && $state !== '' ? $state : 'unknown';
            $states[$state] = ($states[$state] ?? 0) + 1;
        }

        ksort($states);

        // An object, even with no member: an installation with no module would
        // otherwise answer an empty PHP array, which is a JSON array, and the output
        // schema — rightly — says this member is a map of counts.
        return ['total' => count($rows), 'states' => (object) $states];
    }
}
