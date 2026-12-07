<?php

declare(strict_types=1);

use JOOservices\Core\Capability\Registry\CoreCapabilities;

/**
 * The build-time view of the capability registry: the contracts Core ships, with no
 * handler container, because nothing here is executed. The OpenAPI generator and the
 * drift and parity gates read this; the kernel registers the same declaration at boot,
 * so a capability that is described here and not registered there, or the other way
 * round, is exactly the drift the gates catch.
 */
return CoreCapabilities::contracts();
