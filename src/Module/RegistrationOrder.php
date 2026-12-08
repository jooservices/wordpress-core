<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

/**
 * The boot order when nothing else has supplied one: the order modules registered in.
 */
final class RegistrationOrder implements ModuleBootOrder
{
    /**
     * The order the registry already has, which is the order modules registered in.
     */
    public function order(ModuleRegistry $registry): array
    {
        return $registry->all();
    }
}
