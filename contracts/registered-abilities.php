<?php

declare(strict_types=1);

/**
 * The versioned keys of the capabilities the abilities adapter registers. The adapter
 * registers every contract whose exposure enables abilities, so this list is that same
 * set written down for the parity gate, which fails any marked contract missing here.
 */
return ['settings.get@v1', 'settings.set@v1'];
