<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cli\Capability;

/**
 * What one run of a capability command produced.
 *
 * The exit code of a refusal is the catalogue status of its problem code. The output of
 * a refusal is the problem document; the output of a success is the table or the JSON body.
 */
final readonly class CapabilityInvocation
{
    public function __construct(
        public int $exitCode,
        public ?string $problemCode,
        public mixed $body,
        public string $output,
    ) {
    }
}
