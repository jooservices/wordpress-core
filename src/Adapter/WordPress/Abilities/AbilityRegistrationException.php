<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Abilities;

use LogicException;

/**
 * Registering an ability went wrong in a way only a programmer can fix: it was attempted
 * outside the hook WordPress allows, WordPress refused it, or a schema cannot be exposed.
 * It is thrown rather than swallowed so a refused ability is never mistaken for a hidden one.
 */
final class AbilityRegistrationException extends LogicException
{
}
