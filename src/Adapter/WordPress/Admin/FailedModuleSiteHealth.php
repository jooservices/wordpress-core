<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Admin;

/**
 * Puts a failed module boot on the Site Health screen, with the message recorded for it.
 * The admin notice is the warning on every screen; this is the same failure where an
 * operator looks up the health of the site.
 */
final class FailedModuleSiteHealth
{
    private const TEST = 'joos_failed_modules';

    /**
     * Hook the test for the site that is current now.
     * The result is read when Site Health renders, not when the hook is added.
     */
    public static function registerOnSite(): void
    {
        $health = new self();
        add_filter('site_status_tests', [$health, 'register']);
    }

    /**
     * @param array<string, mixed> $tests
     * @return array<string, mixed>
     */
    public function register(array $tests): array
    {
        $direct = $tests['direct'] ?? null;

        if (!is_array($direct)) {
            $direct = [];
        }

        $direct[self::TEST] = [
            'label' => 'JOOservices modules',
            'test' => [$this, 'run'],
        ];
        $tests['direct'] = $direct;

        return $tests;
    }

    /**
     * @return array<string, mixed>
     */
    public function run(): array
    {
        $message = SiteFailedModules::text();

        if ($message === '') {
            return $this->result('good', 'All JOOservices modules booted', 'Every module booted.', 'blue');
        }

        return $this->result('critical', 'A JOOservices module failed to boot', $message, 'red');
    }

    /**
     * @return array<string, mixed>
     */
    private function result(string $status, string $label, string $description, string $color): array
    {
        return [
            'label' => $label,
            'status' => $status,
            'badge' => [
                'label' => 'JOOservices',
                'color' => $color,
            ],
            'description' => '<p>' . htmlspecialchars($description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>',
            'actions' => '',
            'test' => self::TEST,
        ];
    }
}
