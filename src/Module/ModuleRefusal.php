<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

/**
 * Why one module cannot boot, as data and not as an exception: a refused module must not
 * stop the others, so the ordering hands these back beside the order instead of throwing.
 * The code is the stable joos.module.* entry in src/Error/catalogue.json.
 */
final readonly class ModuleRefusal
{
    public const CODE_MISSING = 'joos.module.dependency_missing';

    public const CODE_CYCLE = 'joos.module.dependency_cycle';

    public const CODE_UNAVAILABLE = 'joos.module.dependency_unavailable';

    public const MISSING = 'Module "%s" depends on "%s", which is not registered.';

    public const CYCLE = 'Module "%s" is in a dependency cycle: %s.';

    public const UNAVAILABLE = 'Module "%s" depends on "%s", which cannot boot.';

    private function __construct(public string $key, public string $code, public string $message)
    {
    }

    /**
     * @param list<string> $absent the dependencies nothing registered, in declared order
     */
    public static function missing(string $key, array $absent): self
    {
        $names = implode('", "', $absent);

        return new self($key, self::CODE_MISSING, sprintf(self::MISSING, $key, $names));
    }

    /**
     * @param list<string> $path the cycle from its first module back to it, e.g. a, b, c, a
     */
    public static function cycle(string $key, array $path): self
    {
        return new self($key, self::CODE_CYCLE, sprintf(self::CYCLE, $key, implode(' -> ', $path)));
    }

    public static function unavailable(string $key, string $dependency): self
    {
        return new self($key, self::CODE_UNAVAILABLE, sprintf(self::UNAVAILABLE, $key, $dependency));
    }
}
