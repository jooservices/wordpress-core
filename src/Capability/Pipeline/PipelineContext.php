<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Capability\Contract\CapabilityContract;

/**
 * One dispatch: what is being run, what it was given, and the id that identifies the
 * attempt.
 *
 * The request id is created by the dispatcher rather than by a transport, so the value
 * a REST response reports in its meta, the value the CLI prints and the value the audit
 * record carries are the same one. A transport that invented its own would publish an id
 * that appears in no record.
 */
final readonly class PipelineContext
{
    public function __construct(
        public CapabilityContract $capability,
        public mixed $input,
        public string $requestId,
    ) {
    }
}
