<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Contract\CapabilityHandler;

/**
 * meta.get@v1: answer one meta value for a post, term, user or comment.
 *
 * The input has already been validated against the capability's schema, so the
 * object type is one of the four by the time this runs. A protected key is refused
 * before the read. The value is redacted on the way out, because the answer is the
 * copy that ends up in logs and bug reports.
 */
final readonly class MetaGetHandler implements CapabilityHandler
{
    public function __construct(
        private MetaKeyPolicy $policy,
        private MetaReader $reader,
        private Redactor $redactor,
    ) {
    }

    /**
     * Answers the stored value, or null when the key is absent. The refusal of a
     * protected key happens first, so it never depends on whether the object exists.
     */
    public function handle(mixed $input): mixed
    {
        $target = MetaTarget::from($input, false);
        $this->policy->assertAllowed($target->objectType, $target->key);
        $value = $this->reader->read($target->objectType, $target->objectId, $target->key);

        return [
            'object_type' => $target->objectType,
            'object_id' => $target->objectId,
            'key' => $target->key,
            'value' => $this->redactor->redact($value, $target->key),
        ];
    }
}
