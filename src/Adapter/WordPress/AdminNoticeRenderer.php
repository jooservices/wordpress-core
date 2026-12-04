<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress;

/**
 * Shows a requirement failure to an administrator in the WordPress admin.
 *
 * When the hook functions are absent, as they are when the bootstrap is included
 * without loading WordPress, this returns without calling them.
 */
final class AdminNoticeRenderer
{
    public function render(string $message): void
    {
        if ($message === '' || !function_exists('add_action')) {
            return;
        }

        add_action(
            'admin_notices',
            static function () use ($message): void {
                if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
                    return;
                }

                echo '<div class="notice notice-error"><p>'
                    . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</p></div>';
            },
        );
    }
}
