<?php

declare(strict_types=1);

use JOOservices\Core\Capability\Registry\CapabilityRegistry;

/**
 * The build-time capability registry. It is empty today because no Core
 * capability has shipped yet; modules register their contracts here as they
 * land. The OpenAPI generator and the drift and parity gates read whatever
 * this file returns, so a capability that is registered at runtime but missing
 * here is exactly the drift the gates exist to catch.
 */
return new CapabilityRegistry();
