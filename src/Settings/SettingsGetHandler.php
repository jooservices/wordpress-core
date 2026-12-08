<?php

declare(strict_types=1);

namespace JOOservices\Core\Settings;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;

/**
 * settings.get@v1: answer one allowlisted setting.
 *
 * The input has already been validated against the capability's schema, so the key
 * is a string by the time this runs; what is left to decide is whether Core answers
 * for that key at all.
 */
final readonly class SettingsGetHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedSettings $exposed,
        private SettingsReader $reader,
        private Redactor $redactor,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        $key = is_array($input) ? ($input['key'] ?? null) : null;

        // The schema guarantees the shape, so a key that is not a string here means
        // the capability was dispatched without validation: refusing is the only
        // honest answer, since reading an option named by unknown data is exactly
        // what the allowlist exists to prevent.
        if (!is_string($key)) {
            throw new ProblemException('joos.internal');
        }

        if (!$this->exposed->allows($key)) {
            throw new ProblemException('joos.setting.not_exposed');
        }

        // The value is redacted on the way out as well as on the way into the audit
        // row: an allowlist can be widened by a site, and a response is the one copy of
        // a value that ends up in logs and bug reports.
        return ['key' => $key, 'value' => $this->redactor->redact($this->reader->read($key), $key)];
    }
}
