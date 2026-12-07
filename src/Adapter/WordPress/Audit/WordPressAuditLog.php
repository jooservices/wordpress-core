<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Audit;

use JOOservices\Core\Audit\AuditLog;

/**
 * Reports a failed audit write through WordPress's own log, so it lands wherever the
 * site already sends its errors and needs no second place to look.
 */
final readonly class WordPressAuditLog implements AuditLog
{
    public function failure(string $message): void
    {
        \error_log('JOOservices Core: ' . $message);
    }
}
