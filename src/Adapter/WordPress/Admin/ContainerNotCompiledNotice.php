<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Admin;

/**
 * Warns administrators when Core is using its in-memory container fallback.
 */
final class ContainerNotCompiledNotice
{
    private const MESSAGE = 'The Core service container is not compiled. Core is using its runtime fallback.';

    public static function registerOnSite(bool $compiled): void
    {
        if ($compiled) {
            return;
        }

        $notice = new self();
        add_action('admin_notices', [$notice, 'render']);
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="notice notice-warning"><p>'
            . htmlspecialchars(self::MESSAGE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</p></div>';
    }
}
