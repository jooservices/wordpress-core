<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\PolicyAuthority;

/**
 * capability.grant@v1 and capability.revoke@v1: move one capability on or off a role or
 * a single user.
 *
 * Granting is the most dangerous thing Core does, so the rule is not "may the caller
 * grant" but "may the caller grant this": an actor may only hand on a capability it
 * holds itself. Without that, any account that could reach this operation could give
 * itself manage_options, and Core would be a privilege-escalation tool with a policy
 * check in front of it. Revoking is not bounded the same way, because taking a
 * capability away cannot raise anyone.
 *
 * The caller is read from the dispatch, never from the input: the input is what the
 * caller sent, so a handler that trusted it would let anyone claim to be anyone.
 */
final readonly class CapabilityChangeHandler implements CapabilityHandler
{
    public const GRANT = 'grant';

    public const REVOKE = 'revoke';

    public function __construct(
        private Capabilities $capabilities,
        private CallerUnderWay $caller,
        private PolicyAuthority $authority,
        private string $change,
        private EffectiveCapabilitiesCache $cache,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        $members = RoleInput::members($input);
        $capability = RoleInput::text($members, 'capability');
        $role = RoleInput::optionalText($members, 'role');
        $userId = self::optionalUser($members);

        if (($role === null) === ($userId === null)) {
            throw ProblemException::validation([
                new FieldError('/role', 'invalid', 'Name exactly one of a role or a user to change.'),
            ]);
        }

        if ($this->change === self::GRANT) {
            $this->requireTheCallerHoldsIt($capability);
        }

        return $role !== null
            ? $this->changeRole($role, $capability)
            : $this->changeUser((int) $userId, $capability);
    }

    /**
     * An actor may only hand on what it holds. The policy authority is asked, so what
     * counts as holding a capability stays WordPress's answer, filters included.
     */
    private function requireTheCallerHoldsIt(string $capability): void
    {
        $actor = $this->caller->actor();

        if ($actor === null || !$this->authority->permits($actor, new PolicyRequirement($capability))) {
            throw new ProblemException('joos.capability.not_held');
        }
    }

    /**
     * @return array{target: string, role: string, capability: string, changed: bool}
     */
    private function changeRole(string $slug, string $capability): array
    {
        $held = $this->capabilities->roleHas($slug, $capability);

        if ($held === null) {
            throw new ProblemException('joos.not_found');
        }

        $changed = $held !== ($this->change === self::GRANT);

        if ($changed) {
            $this->change === self::GRANT
                ? $this->capabilities->grantToRole($slug, $capability)
                : $this->capabilities->revokeFromRole($slug, $capability);
            $this->cache->invalidate();
        }

        return ['target' => 'role', 'role' => $slug, 'capability' => $capability, 'changed' => $changed];
    }

    /**
     * @return array{target: string, user: int, capability: string, changed: bool}
     */
    private function changeUser(int $userId, string $capability): array
    {
        $held = $this->capabilities->userHasOfTheirOwn($userId, $capability);

        if ($held === null) {
            throw new ProblemException('joos.not_found');
        }

        $changed = $held !== ($this->change === self::GRANT);

        if ($changed) {
            $this->change === self::GRANT
                ? $this->capabilities->grantToUser($userId, $capability)
                : $this->capabilities->revokeFromUser($userId, $capability);
            $this->cache->invalidate();
        }

        return ['target' => 'user', 'user' => $userId, 'capability' => $capability, 'changed' => $changed];
    }

    /**
     * @param array<mixed> $members
     */
    private static function optionalUser(array $members): ?int
    {
        $user = $members['user'] ?? null;

        if ($user === null) {
            return null;
        }

        if (!is_int($user) || $user < 1) {
            throw ProblemException::validation([
                new FieldError('/user', 'invalid', 'A user is a positive whole number.'),
            ]);
        }

        return $user;
    }
}
