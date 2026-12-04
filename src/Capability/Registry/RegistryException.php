<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Registry;

use RuntimeException;

abstract class RegistryException extends RuntimeException
{
    public function __construct(
        string $message,
        private string $stableCode,
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->stableCode;
    }
}
