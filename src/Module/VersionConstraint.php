<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

final readonly class VersionConstraint
{
    public function __construct(
        private VersionOperator $operator,
        private SemVer $version,
    ) {
    }

    public function matches(SemVer $version): bool
    {
        return $this->operator->matches($version->compare($this->version));
    }
}
