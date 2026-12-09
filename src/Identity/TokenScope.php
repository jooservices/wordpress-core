<?php

declare(strict_types=1);

namespace JOOservices\Core\Identity;

use InvalidArgumentException;
use JOOservices\Core\Capability\Contract\CapabilityKey;

/**
 * What a token may do: the capability keys it was issued for, and nothing else.
 *
 * A scope is a list rather than a pattern on purpose. An integration asks for the
 * operations it needs, and whoever reads the row later can see exactly what was handed
 * out; a pattern would have to be interpreted again every time, and a capability added
 * to Core later would quietly fall inside it.
 */
final readonly class TokenScope
{
    /** @var list<string> the capability keys, as they are written on a contract */
    public array $capabilities;

    /**
     * @param list<string> $capabilities
     */
    public function __construct(array $capabilities)
    {
        $keys = [];

        foreach ($capabilities as $capability) {
            // Parsing each one here is what makes a scope a scope: a name that is not a
            // capability key could never match a dispatch, so a token carrying it would
            // be a token nobody can explain.
            $keys[] = CapabilityKey::fromString($capability)->toString();
        }

        $keys = array_values(array_unique($keys));

        if ($keys === []) {
            throw new InvalidArgumentException('A token scope names at least one capability.');
        }

        sort($keys);
        $this->capabilities = $keys;
    }

    /**
     * The scope a stored row holds, or null when the row holds something else. A row Core
     * cannot read is not treated as an empty scope: an empty scope would be a token that
     * may do nothing, and answering that for a row we failed to read would turn a storage
     * fault into a silent refusal.
     */
    public static function fromJson(string $json): ?self
    {
        $decoded = json_decode($json, true);

        if (!is_array($decoded)) {
            return null;
        }

        $capabilities = [];

        foreach ($decoded as $capability) {
            if (!is_string($capability)) {
                return null;
            }

            $capabilities[] = $capability;
        }

        try {
            return new self($capabilities);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function allows(CapabilityKey $key): bool
    {
        return in_array($key->toString(), $this->capabilities, true);
    }

    public function toJson(): string
    {
        // A list of capability keys is always encodable, and the flag says so rather than
        // leaving a fallback nothing can reach: an empty scope answered here would be a
        // token that may do nothing.
        return json_encode($this->capabilities, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
