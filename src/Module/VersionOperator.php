<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

enum VersionOperator
{
    case GreaterOrEqual;
    case Greater;
    case LessOrEqual;
    case Less;
    case Equal;
    case NotEqual;

    public function matches(int $compared): bool
    {
        // Match on an enum compiles a throw for the case that cannot happen,
        // and that throw is a branch the coverage gate still counts.
        if ($this === self::GreaterOrEqual) {
            return $compared >= 0;
        }

        if ($this === self::Greater) {
            return $compared > 0;
        }

        if ($this === self::LessOrEqual) {
            return $compared <= 0;
        }

        if ($this === self::Less) {
            return $compared < 0;
        }

        if ($this === self::Equal) {
            return $compared === 0;
        }

        return $compared !== 0;
    }
}
