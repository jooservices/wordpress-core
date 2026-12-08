<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Contract\CapabilityHandler;

/**
 * meta.set@v1: store one meta value for a post, term, user or comment.
 *
 * The answer carries the value as it was sent, put through the redactor first: a
 * caller that just wrote a credential does not need it read back, and the answer is
 * copied into logs and bug reports where the audit row's own redaction would not help.
 */
final readonly class MetaSetHandler implements CapabilityHandler
{
    public function __construct(
        private MetaKeyPolicy $policy,
        private MetaWriter $writer,
        private Redactor $redactor,
    ) {
    }

    /**
     * Stores the value and answers whether it changed. A protected key is refused
     * before the write, so the refusal cannot create meta for an object.
     */
    public function handle(mixed $input): mixed
    {
        $target = MetaTarget::from($input, true);
        $this->policy->assertAllowed($target->objectType, $target->key);

        return [
            'object_type' => $target->objectType,
            'object_id' => $target->objectId,
            'key' => $target->key,
            'value' => $this->redactor->redact($target->value, $target->key),
            'changed' => $this->writer->write($target->objectType, $target->objectId, $target->key, $target->value),
        ];
    }
}
