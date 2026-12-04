<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

enum TransactionMode: string
{
    case NONE = 'none';
    case OPTIONAL = 'optional';
    case REQUIRED = 'required';
}
