<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

use InvalidArgumentException;

final readonly class CapabilityKey
{
    private const PATTERN = '/\A([a-z][a-z0-9]*(?:[._-][a-z0-9]+)*)@v([1-9][0-9]*)\z/';

    private function __construct(
        public string $name,
        public int $version,
    ) {
    }

    public static function fromString(string $value): self
    {
        if (preg_match(self::PATTERN, $value, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf('Capability key "%s" must use the name@vN form.', $value));
        }

        $version = filter_var(
            $matches[2],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if (!is_int($version)) {
            throw new InvalidArgumentException(sprintf('Capability key "%s" has an unsupported version.', $value));
        }

        return new self($matches[1], $version);
    }

    public function toString(): string
    {
        return sprintf('%s@v%d', $this->name, $this->version);
    }
}
