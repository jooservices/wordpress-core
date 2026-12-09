<?php

declare(strict_types=1);

namespace JOOservices\Core\Identity;

/**
 * The server variables of the request being served, read once and handed on.
 *
 * It exists so that nothing which resolves an identity reads a superglobal: the one place
 * that touches $_SERVER is the container's own factory, and everything else is given what
 * it needs. That is also what lets a test present a header without a web server.
 */
final readonly class RequestEnvironment
{
    /**
     * @param array<string, mixed> $server
     */
    public function __construct(public array $server = [])
    {
    }

    public function header(string $name): ?string
    {
        $value = $this->server[$name] ?? null;

        return is_string($value) ? $value : null;
    }
}
