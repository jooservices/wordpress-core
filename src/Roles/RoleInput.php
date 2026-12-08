<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

use JOOservices\Core\Error\ProblemException;

/**
 * Reads the members of a validated role input.
 *
 * The schema has already vouched for the shape, so a member of the wrong type here means
 * the capability was dispatched without validation. That is a fault and not a refusal,
 * and keeping the check in one place gives the four handlers one answer to it.
 */
final class RoleInput
{
    /**
     * @return array<mixed>
     */
    public static function members(mixed $input): array
    {
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        return $input;
    }

    /**
     * @param array<mixed> $input
     */
    public static function text(array $input, string $member): string
    {
        $value = $input[$member] ?? null;

        if (!is_string($value)) {
            throw new ProblemException('joos.internal');
        }

        return $value;
    }

    /**
     * A member that may be left out.
     *
     * @param array<mixed> $input
     */
    public static function optionalText(array $input, string $member): ?string
    {
        return array_key_exists($member, $input) ? self::text($input, $member) : null;
    }

    /**
     * The capability map, or null when the input leaves it out.
     *
     * @param array<mixed> $input
     * @return array<string, bool>|null
     */
    public static function capabilities(array $input): ?array
    {
        if (!array_key_exists('capabilities', $input)) {
            return null;
        }

        if (!is_array($input['capabilities'])) {
            throw new ProblemException('joos.internal');
        }

        $map = [];

        foreach ($input['capabilities'] as $name => $granted) {
            if (!is_bool($granted)) {
                throw new ProblemException('joos.internal');
            }

            // PHP turns a numeric capability name into an integer key.
            $map[(string) $name] = $granted;
        }

        return $map;
    }
}
