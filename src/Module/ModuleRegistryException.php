<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use RuntimeException;

/**
 * A module could not be collected. The message names the module; the code is the
 * stable joos.module.* entry in src/Error/catalogue.json.
 */
final class ModuleRegistryException extends RuntimeException
{
    public const CODE_DUPLICATE = 'joos.module.duplicate';

    public const CODE_CLOSED = 'joos.module.registry_closed';

    public const DUPLICATE = 'Module "%s" is already registered from "%s"; "%s" cannot register it again.';

    public const LATE = 'The module registry is closed; "%s" was registered after boot.';

    public const FIRED = 'The hook "%s" has already fired; modules are collected once.';

    private function __construct(string $message, private readonly string $errorCode)
    {
        parent::__construct($message);
    }

    public static function duplicate(string $key, string $firstFile, string $secondFile): self
    {
        return new self(sprintf(self::DUPLICATE, $key, $firstFile, $secondFile), self::CODE_DUPLICATE);
    }

    public static function late(string $key): self
    {
        return new self(sprintf(self::LATE, $key), self::CODE_CLOSED);
    }

    public static function alreadyFired(string $hook): self
    {
        return new self(sprintf(self::FIRED, $hook), self::CODE_CLOSED);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
