<?php

declare(strict_types=1);

namespace JOOservices\Core\Meta;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Contract\CapabilityHandler;

/**
 * meta.delete@v1: remove one meta key, or one value of a multi-value key.
 *
 * A protected key is refused before anything is removed, so the refusal never says
 * whether the object holds that key. A key or value the object does not hold is
 * answered as nothing deleted, not as a missing object: the object was found and the
 * request was safe to repeat.
 */
final readonly class MetaDeleteHandler implements CapabilityHandler
{
    public function __construct(
        private MetaKeyPolicy $policy,
        private MetaWriter $writer,
        private Redactor $redactor,
    ) {
    }

    /**
     * Removes what was asked for and says which scope was answered. The value is
     * redacted like a write's, because it is the copy that ends up in logs and bug
     * reports; a whole-key delete has no value to report.
     */
    public function handle(mixed $input): mixed
    {
        $target = MetaTarget::from($input, false, true);
        $this->policy->assertAllowed($target->objectType, $target->key);

        return [
            'object_type' => $target->objectType,
            'object_id' => $target->objectId,
            'key' => $target->key,
            'scope' => $target->hasValue ? 'value' : 'key',
            'value' => $target->hasValue
                ? $this->redactor->redact($target->value, $target->key)
                : null,
            'deleted' => $this->writer->delete(
                $target->objectType,
                $target->objectId,
                $target->key,
                $target->value,
                $target->hasValue,
            ),
        ];
    }
}
