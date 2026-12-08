<?php

declare(strict_types=1);

namespace JOOservices\Core\Settings;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;

/**
 * settings.set@v1: store one allowlisted setting.
 *
 * The answer carries the value as it was stored, put through the redactor first: a
 * caller that just wrote a credential does not need it read back, and the answer is
 * copied into logs and bug reports where the audit row's own redaction would not help.
 */
final readonly class SettingsSetHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedSettings $exposed,
        private SettingsWriter $writer,
        private Redactor $redactor,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        // The schema guarantees both members, so anything else here means the capability
        // was dispatched without validation, which is a fault and not a refusal.
        if (!is_array($input) || !array_key_exists('value', $input)) {
            throw new ProblemException('joos.internal');
        }

        $key = $input['key'] ?? null;

        if (!is_string($key)) {
            throw new ProblemException('joos.internal');
        }

        if (!$this->exposed->allows($key)) {
            throw new ProblemException('joos.setting.not_exposed');
        }

        return [
            'key' => $key,
            'value' => $this->redactor->redact($input['value'], $key),
            'changed' => $this->writer->write($key, $input['value']),
        ];
    }
}
