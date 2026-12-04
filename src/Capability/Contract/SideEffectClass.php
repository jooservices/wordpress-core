<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

enum SideEffectClass: string
{
    case PURE = 'pure';
    case LOCAL_WRITE = 'local_write';
    case EXTERNAL = 'external';
    case MIXED = 'mixed';
}
