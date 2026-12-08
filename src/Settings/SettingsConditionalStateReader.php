<?php

declare(strict_types=1);

namespace JOOservices\Core\Settings;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Etag\ConditionalStateReader;
use JOOservices\Core\Error\ProblemException;

/**
 * The current represented state of one setting, in the shape settings.get returns.
 *
 * The write is guarded against the state the caller last read, so this reader answers
 * the same representation a read answers: the key and the stored value put through the
 * redactor, because the ETag a read reported and the ETag a write compares must be the
 * same value.
 */
final readonly class SettingsConditionalStateReader implements ConditionalStateReader
{
    public function __construct(
        private SettingsReader $reader,
        private Redactor $redactor,
    ) {
    }

    public function currentState(mixed $input): mixed
    {
        $key = is_array($input) ? ($input['key'] ?? null) : null;

        // The schema guarantees the key is a string, so anything else here means the
        // capability was dispatched without validation: refusing is the only honest
        // answer, since reading an option named by unknown data is what the allowlist
        // exists to prevent.
        if (!is_string($key)) {
            throw new ProblemException('joos.internal');
        }

        return ['key' => $key, 'value' => $this->redactor->redact($this->reader->read($key), $key)];
    }
}
