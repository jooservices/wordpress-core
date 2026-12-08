<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Etag;

/**
 * Declares that a write to a capability must carry If-Match.
 *
 * The declaration sits on the contract, so the pipeline, the generated description and
 * the client all learn which writes are guarded from the same place, and no list of
 * capability names decides it. A capability that does not declare this writes as it
 * always did; one that does is refused when the caller sends no If-Match and refused
 * when the If-Match it sends no longer names the state it is about to change.
 */
final readonly class ConditionalWrite
{
}
