<?php

declare(strict_types=1);

namespace JOOservices\Core\Settings;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;

/**
 * settings.delete@v1: remove one allowlisted setting.
 *
 * A key outside the allowlist is refused with the same code a write uses, before
 * anything is removed, so the refusal never says whether the site holds that option.
 * An allowlisted key the site does not store is reported as missing: a success there
 * would tell the caller the option was removed when the site did not change.
 */
final readonly class SettingsDeleteHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedSettings $exposed,
        private SettingsWriter $writer,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        // The schema guarantees the key, so anything else here means the capability was
        // dispatched without validation, which is a fault and not a refusal.
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $key = $input['key'] ?? null;

        if (!is_string($key)) {
            throw new ProblemException('joos.internal');
        }

        if (!$this->exposed->allows($key)) {
            throw new ProblemException('joos.setting.not_exposed');
        }

        if (!$this->writer->delete($key)) {
            throw new ProblemException('joos.not_found');
        }

        return ['key' => $key];
    }
}
