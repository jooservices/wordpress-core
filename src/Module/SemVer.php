<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use InvalidArgumentException;

/**
 * A stable major.minor.patch version. Components have no leading zeroes.
 */
final readonly class SemVer
{
    private const PATTERN = '/\A(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})\z/';

    private function __construct(
        public int $major,
        public int $minor,
        public int $patch,
    ) {
    }

    public static function parse(string $version): self
    {
        if (preg_match(self::PATTERN, $version, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf('Version "%s" is not a stable version.', $version));
        }

        return new self((int) $matches[1], (int) $matches[2], (int) $matches[3]);
    }

    public function compare(self $other): int
    {
        return [$this->major, $this->minor, $this->patch] <=> [$other->major, $other->minor, $other->patch];
    }
}
