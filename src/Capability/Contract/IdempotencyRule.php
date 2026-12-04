<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

enum IdempotencyRule: string
{
    case NONE = 'none';
    case IDEMPOTENT = 'idempotent';
    case KEY_REQUIRED = 'key_required';
}
