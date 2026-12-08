<?php

declare(strict_types=1);

namespace JOOservices\Core\Audit;

/**
 * Where a failure that happened while recording an audit row is reported.
 *
 * An audit write must never decide whether a request succeeds, so when it fails the
 * failure has to go somewhere that is not the response. This is that somewhere, and it
 * is a port because what "somewhere" means is the site's business, not Core's.
 */
interface AuditLog
{
    public function failure(string $message): void;
}
