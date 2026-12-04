<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Admin;

use JOOservices\Core\Adapter\WordPress\Cli\SiteSchema;

/**
 * Tells an administrator when a migration is outstanding.
 *
 * The notice is a warning, not an error: the site is up, and the migration is
 * waiting for wp joos core migrate. Rendering it only reads the report.
 */
final class PendingMigrationNotice
{
    /** @var callable(): string */
    private $message;

    /**
     * @param callable(): string $message the notice text, empty when nothing is outstanding
     */
    public function __construct(callable $message)
    {
        $this->message = $message;
    }

    /**
     * Hook the notice for the site that is current now.
     * The text is read when the admin renders, not when the hook is added.
     */
    public static function registerOnSite(): void
    {
        $notice = new self(static function (): string {
            return SiteSchema::reporter()->report()->notice();
        });
        $notice->register();
    }

    public function register(): void
    {
        add_action('admin_notices', [$this, 'render']);
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $message = ($this->message)();

        if ($message === '') {
            return;
        }

        echo '<div class="notice notice-warning"><p>'
            . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</p></div>';
    }
}
