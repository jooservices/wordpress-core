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
        /**
         * The If-Match precondition the caller sent, or null when there is none. It
         * travels on the context rather than the input so validation never sees it and
         * the transport is free to carry it however its protocol does.
         */
        public ?string $ifMatch = null,
        /**
         * The Idempotency-Key the caller sent, or null when there is none. Like the
         * precondition it travels on the context: it is a statement about the attempt
         * rather than a member of the input, and validation never sees it.
         */
        public ?string $idempotencyKey = null,
    ) {
    }
}
