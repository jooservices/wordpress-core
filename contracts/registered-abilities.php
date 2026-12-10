<?php

declare(strict_types=1);

/**
 * The versioned keys of the capabilities the abilities adapter registers. The adapter
 * registers every contract whose exposure enables abilities, so this list is that same
 * set written down for the parity gate, which fails any marked contract missing here.
 */
return [
    'settings.get@v1',
    'settings.set@v1',
    'settings.list@v1',
    'settings.delete@v1',
    'cache.get@v1',
    'cache.set@v1',
    'cache.delete@v1',
    'cache.flush@v1',
    'meta.get@v1',
    'meta.set@v1',
    'meta.list@v1',
    'meta.delete@v1',
    'role.create@v1',
    'role.get@v1',
    'role.update@v1',
    'role.delete@v1',
    'schedule.list@v1',
    'schedule.get@v1',
    'capability.grant@v1',
    'capability.revoke@v1',
    'capability.effective@v1',
    'schedule.create@v1',
    'schedule.update@v1',
    'schedule.delete@v1',
    'transient.get@v1',
    'transient.set@v1',
    'transient.delete@v1',
    'module.list@v1',
    'status.get@v1',
    'capability.list@v1',
    'audit.list@v1',
];
