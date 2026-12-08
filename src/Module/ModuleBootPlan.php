<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

/**
 * What the dependency ordering decided: the keys to boot in order, and the modules that
 * cannot boot with the reason for each. JOOWP-97 boots from the first and records the second;
 * keeping both in one value means neither can be read without the other being known.
 */
final readonly class ModuleBootPlan
{
    /**
     * @param list<string> $order module keys, every module after the modules it depends on
     * @param list<ModuleRefusal> $refusals the modules left out, in registration order
     */
    public function __construct(public array $order, public array $refusals)
    {
    }
}
