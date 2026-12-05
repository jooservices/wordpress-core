<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use InvalidArgumentException;

/**
 * A stable version range. Caret keeps the left-most non-zero component fixed:
 * ^1.2.3 is >=1.2.3 <2.0.0, ^0.1 is >=0.1.0 <0.2.0, and ^0.0.3 is >=0.0.3 <0.0.4.
 */
final class VersionRange
{
    private const BODY = '(\^|~|>=|<=|!=|>|<|=)?\s*(?:(\*)|'
        . '((?:0|[1-9][0-9]{0,8}))(?:\.((?:0|[1-9][0-9]{0,8})|\*|x|X))?'
        . '(?:\.((?:0|[1-9][0-9]{0,8})|\*|x|X))?)';

    /** @param list<list<VersionConstraint>> $groups */
    private function __construct(private array $groups)
    {
    }

    public static function matches(string $range, string $version): bool
    {
        return self::parse($range)->satisfiedBy(SemVer::parse($version));
    }

    public static function parse(string $range): self
    {
        $trimmed = trim($range);

        if ($trimmed === '') {
            self::invalid($range);
        }

        $groups = [];

        foreach (explode('||', $trimmed) as $piece) {
            $groups[] = self::constraints(trim($piece), $range);
        }

        return new self($groups);
    }

    public function satisfiedBy(SemVer $version): bool
    {
        foreach ($this->groups as $group) {
            if (self::allMatch($group, $version)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<VersionConstraint> $group
     */
    private static function allMatch(array $group, SemVer $version): bool
    {
        foreach ($group as $constraint) {
            if (!$constraint->matches($version)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<VersionConstraint>
     */
    private static function constraints(string $piece, string $range): array
    {
        if ($piece === '') {
            self::invalid($range);
        }

        $constraints = [];
        $rest = $piece;

        while ($rest !== '') {
            if ($constraints !== []) {
                if (preg_match('/\A(?:\s*,\s*|\s+)/', $rest, $separator) !== 1) {
                    self::invalid($range);
                }

                $rest = substr($rest, strlen($separator[0]));

                if ($rest === '') {
                    self::invalid($range);
                }
            }

            if (preg_match('/\A' . self::BODY . '/', $rest, $matches) !== 1) {
                self::invalid($range);
            }

            foreach (self::expand($matches, $range) as $constraint) {
                $constraints[] = $constraint;
            }

            $rest = substr($rest, strlen($matches[0]));
        }

        return $constraints;
    }

    /**
     * @param array<int, string> $matches
     *
     * @return list<VersionConstraint>
     */
    private static function expand(array $matches, string $range): array
    {
        $operator = $matches[1];
        $star = $matches[2] === '*';
        $majorText = $matches[3] ?? '';
        $minorRaw = $matches[4] ?? '';
        $patchRaw = $matches[5] ?? '';

        if ($star) {
            if ($operator !== '') {
                self::invalid($range);
            }

            return [self::constraint(VersionOperator::GreaterOrEqual, 0, 0, 0)];
        }

        $major = (int) $majorText;
        $minorWild = self::wild($minorRaw);
        $patchWild = self::wild($patchRaw);

        if ($minorWild && $patchRaw !== '') {
            self::invalid($range);
        }

        if ($minorWild || $patchWild) {
            if ($operator !== '') {
                self::invalid($range);
            }

            if ($minorWild) {
                return [
                    self::constraint(VersionOperator::GreaterOrEqual, $major, 0, 0),
                    self::constraint(VersionOperator::Less, $major + 1, 0, 0),
                ];
            }

            $minor = (int) $minorRaw;

            return [
                self::constraint(VersionOperator::GreaterOrEqual, $major, $minor, 0),
                self::constraint(VersionOperator::Less, $major, $minor + 1, 0),
            ];
        }

        $hasMinor = $minorRaw !== '';
        $hasPatch = $patchRaw !== '';
        $minor = $hasMinor ? (int) $minorRaw : 0;
        $patch = $hasPatch ? (int) $patchRaw : 0;
        $count = 1 + ($hasMinor ? 1 : 0) + ($hasPatch ? 1 : 0);

        if ($operator === '^') {
            return self::caret($major, $minor, $patch, $count);
        }

        if ($operator === '~') {
            return self::tilde($major, $minor, $patch, $count);
        }

        if ($count !== 3) {
            self::invalid($range);
        }

        if ($operator === '' || $operator === '=') {
            $parsed = VersionOperator::Equal;
        } elseif ($operator === '>=') {
            $parsed = VersionOperator::GreaterOrEqual;
        } elseif ($operator === '>') {
            $parsed = VersionOperator::Greater;
        } elseif ($operator === '<=') {
            $parsed = VersionOperator::LessOrEqual;
        } elseif ($operator === '<') {
            $parsed = VersionOperator::Less;
        } else {
            $parsed = VersionOperator::NotEqual;
        }

        return [self::constraint($parsed, $major, $minor, $patch)];
    }

    /**
     * Caret allows changes that do not modify the left-most non-zero component.
     *
     * @return list<VersionConstraint>
     */
    private static function caret(int $major, int $minor, int $patch, int $count): array
    {
        if ($major !== 0 || $count === 1) {
            $upperMajor = $major + 1;
            $upperMinor = 0;
            $upperPatch = 0;
        } elseif ($minor !== 0 || $count === 2) {
            $upperMajor = $major;
            $upperMinor = $minor + 1;
            $upperPatch = 0;
        } else {
            $upperMajor = $major;
            $upperMinor = $minor;
            $upperPatch = $patch + 1;
        }

        return [
            self::constraint(VersionOperator::GreaterOrEqual, $major, $minor, $patch),
            self::constraint(VersionOperator::Less, $upperMajor, $upperMinor, $upperPatch),
        ];
    }

    /**
     * @return list<VersionConstraint>
     */
    private static function tilde(int $major, int $minor, int $patch, int $count): array
    {
        if ($count === 3) {
            $upperMajor = $major;
            $upperMinor = $minor + 1;
            $upperPatch = 0;
        } else {
            $upperMajor = $major + 1;
            $upperMinor = 0;
            $upperPatch = 0;
        }

        return [
            self::constraint(VersionOperator::GreaterOrEqual, $major, $minor, $patch),
            self::constraint(VersionOperator::Less, $upperMajor, $upperMinor, $upperPatch),
        ];
    }

    private static function wild(string $component): bool
    {
        return $component === '*' || $component === 'x' || $component === 'X';
    }

    private static function constraint(VersionOperator $operator, int $major, int $minor, int $patch): VersionConstraint
    {
        return new VersionConstraint($operator, SemVer::parse($major . '.' . $minor . '.' . $patch));
    }

    private static function invalid(string $range): never
    {
        throw new InvalidArgumentException(sprintf('Version range "%s" is not valid.', $range));
    }
}
