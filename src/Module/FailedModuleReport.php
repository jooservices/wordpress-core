<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use JOOservices\Core\Persistence\Repository\ModuleStateRepository;

/**
 * The failed modules an operator can be shown, read from joos_module_state.
 * Both the admin notice and Site Health speak from this, so a module is named once.
 */
final class FailedModuleReport
{
    public function __construct(private readonly ModuleStateRepository $states)
    {
    }

    /**
     * The modules recorded as failed. An active module is not a failure to show.
     *
     * @return list<FailedModule>
     */
    public function failures(): array
    {
        $failures = [];

        foreach ($this->states->all() as $row) {
            if (($row['state'] ?? '') !== SafeModuleBoot::FAILED) {
                continue;
            }

            $failures[] = new FailedModule(
                $this->column($row, 'module'),
                $this->column($row, 'version'),
                $this->column($row, 'message'),
            );
        }

        return $failures;
    }

    /**
     * The sentence the notices show. Empty when every module booted.
     */
    public function text(): string
    {
        $parts = [];

        foreach ($this->failures() as $failure) {
            $parts[] = sprintf('Module "%s" failed to boot: %s', $failure->module, $failure->message);
        }

        return implode(' ', $parts);
    }

    /**
     * A column as text. A missing or null column is an empty string, so the notice still has a sentence.
     *
     * @param array<string, string|null> $row
     */
    private function column(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return is_string($value) ? $value : '';
    }
}
