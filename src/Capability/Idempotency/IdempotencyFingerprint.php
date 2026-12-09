<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Idempotency;

use JOOservices\Core\Capability\Contract\CapabilityKey;

/**
 * The fingerprint of one request: what the caller asked for, as a value that can be
 * compared with what the same key asked for the first time.
 *
 * Two attempts of the same request must produce the same fingerprint however the
 * transport ordered the input, so the members are sorted before they are encoded. The
 * capability key is part of the fingerprint because the same input means something
 * different to another capability.
 */
final readonly class IdempotencyFingerprint
{
    public static function of(CapabilityKey $capability, mixed $input): string
    {
        return hash('sha256', $capability->toString() . "\0" . self::encode(self::sorted($input)));
    }

    /**
     * The input with every member sorted by name, at every depth. A list keeps its
     * order, because the order of a list is part of what the caller sent.
     */
    private static function sorted(mixed $input): mixed
    {
        if (is_object($input)) {
            $input = get_object_vars($input);
        }

        if (!is_array($input)) {
            return $input;
        }

        $sorted = array_map(static fn (mixed $member): mixed => self::sorted($member), $input);

        if (!array_is_list($sorted)) {
            ksort($sorted);
        }

        return $sorted;
    }

    /**
     * The sorted input as JSON. An input JSON cannot carry, one holding a resource or a
     * NAN, is fingerprinted by its type instead: no transport sends such a value, and a
     * fingerprint that threw would turn a strange input into a fault rather than letting
     * the capability's own validation refuse it.
     */
    private static function encode(mixed $input): string
    {
        $json = json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return is_string($json) ? $json : get_debug_type($input);
    }
}
