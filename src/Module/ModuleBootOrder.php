<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

/**
 * Where the boot order comes from.
 *
 * The boot walks the list this returns and does not sort it. Registration order
 * is the list this tree supplies. A dependency order replaces that list by
 * implementing this, without the boot itself changing.
 */
interface ModuleBootOrder
{
    /**
     * The modules in the order they should boot. The boot does not sort this list.
     *
     * @return list<ModuleRegistration>
     */
    public function order(ModuleRegistry $registry): array;
}
