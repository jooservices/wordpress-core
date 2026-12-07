<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Audit;

use JOOservices\Core\Audit\AuditLog;

/**
 * Keeps the failures the audit stage reported, so a test can read what an operator
 * would find in the site's log.
 */
final class RecordingAuditLog implements AuditLog
{
    /** @var list<string> */
    public array $messages = [];

    public function failure(string $message): void
    {
        $this->messages[] = $message;
    }
}
