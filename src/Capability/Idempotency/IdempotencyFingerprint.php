<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Idempotency;

use JOOservices\Core\Capability\Contract\CapabilityKey;

/**
 * The fingerprint of one request: what the caller asked for, as a value that can be
 * compared with what the same key asked for the first time.
 *
 * Two attempts of the same request must produce the same fingerprint however the
 * transport ordered the members, so a map is written out by name; a list keeps its order,
 * because the order of a list is part of what the caller sent. A map and a list are never
 * written the same way, so a map whose names happen to be "0", "1" is not the list of
 * those values. The capability key is part of the fingerprint, because the same input
 * means something different to another capability.
 *
 * One limit is worth knowing: an input that reached Core as a PHP array has already lost
 * the difference between {"0":"x"} and ["x"], because those are one array in PHP. The
 * distinction holds for every input that arrives as a decoded object, and for every
 * member nested inside one.
 */
final readonly class IdempotencyFingerprint
{
    public static function of(CapabilityKey $capability, mixed $input): string
    {
        return hash('sha256', $capability->toString() . "\0" . self::canonical($input));
    }

    /**
     * One request, written out so that two equal requests write the same string and two
     * different ones do not. Each kind of value says which kind it is, so a map, a list
     * and a text that happen to hold the same characters are told apart.
     */
    private static function canonical(mixed $input): string
    {
        if (is_object($input)) {
            return 'm' . self::members(get_object_vars($input));
        }

        if (is_array($input)) {
            return array_is_list($input)
                ? 'l[' . implode(',', array_map(static fn (mixed $m): string => self::canonical($m), $input)) . ']'
                : 'm' . self::members($input);
        }

        return 's' . self::scalar($input);
    }

    /**
     * The members of a map, by name. Names are compared as the strings they are, because
     * the default comparison would order "10" before "9" on one input and not on another.
     *
     * @param array<array-key, mixed> $members
     */
    private static function members(array $members): string
    {
        $written = [];

        foreach ($members as $name => $value) {
            $written[(string) $name] = self::canonical($value);
        }

        ksort($written, SORT_STRING);
        $parts = [];

        foreach ($written as $name => $value) {
            $parts[] = json_encode($name, JSON_UNESCAPED_UNICODE) . ':' . $value;
        }

        return '{' . implode(',', $parts) . '}';
    }

    /**
     * A value that is not a map or a list. JSON writes most of them; a value JSON cannot
     * carry, a resource or a NAN, is written out by export instead, so two such requests
     * are still two requests rather than one. No transport sends such a value, and a
     * fingerprint that threw would turn a strange input into a fault rather than letting
     * the capability's own validation refuse it.
     */
    private static function scalar(mixed $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return is_string($json) ? $json : var_export($value, true);
    }
}
