<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pagination;

use JOOservices\Core\Capability\Pagination\CursorSigner;

/**
 * Signs with a fixed key, so a test can say what a cursor from another site looks like.
 */
final readonly class TestSigner implements CursorSigner
{
    public function __construct(private string $key = 'the-site-secret')
    {
    }

    public function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->key, true);
    }

    public function verify(string $payload, string $signature): bool
    {
        return hash_equals($this->sign($payload), $signature);
    }
}
