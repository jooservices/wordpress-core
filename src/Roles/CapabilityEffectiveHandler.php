<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\PolicyAuthority;

/**
 * capability.effective@v1: the capabilities one user holds in effect, each marked with
 * its source.
 *
 * The capability's own policy is read, which every account holds, because a caller has
 * a right to know what it can do itself. Reading another user is a different thing: it
 * is what list_users exists for, and it is checked here rather than on the contract,
 * because the policy stage runs before the handler and a contract that required
 * list_users would refuse a subscriber reading its own capabilities too.
 */
final readonly class CapabilityEffectiveHandler implements CapabilityHandler
{
    /**
     * What a caller must hold to read the capabilities of a user other than itself.
     * WordPress asks the same before it lists users at all.
     */
    private const OTHER_USER_POLICY = 'list_users';

    public function __construct(
        private Capabilities $capabilities,
        private EffectiveCapabilitiesCache $cache,
        private CallerUnderWay $caller,
        private PolicyAuthority $authority,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        $actor = $this->caller->actor();

        // The pipeline resolves the caller before this runs, so a handler reached without
        // one is a dispatch that skipped authentication. Refusing is the only answer that
        // does not pretend to know who is asking.
        if ($actor === null) {
            throw new ProblemException('joos.forbidden');
        }

        $target = $this->targetUser(RoleInput::members($input), $actor->id);

        if ($target !== $actor->id) {
            $this->requireTheCallerMayReadAnotherUser($actor);
        }

        $cached = $this->cache->lookup($target);

        if ($cached !== null) {
            return $this->answer($target, $cached);
        }

        $effective = $this->capabilities->effectiveFor($target);

        if ($effective === null) {
            throw new ProblemException('joos.not_found');
        }

        $this->cache->remember($target, $effective);

        return $this->answer($target, $effective);
    }

    /**
     * Reading somebody else is what list_users exists for. It is asked here rather than
     * on the contract, because the policy stage runs before the handler and a contract
     * that required it would refuse a subscriber reading its own capabilities too.
     */
    private function requireTheCallerMayReadAnotherUser(Actor $actor): void
    {
        if (!$this->authority->permits($actor, new PolicyRequirement(self::OTHER_USER_POLICY))) {
            throw new ProblemException('joos.forbidden');
        }
    }

    /**
     * The user the answer is about: the one named in the input, or the caller itself
     * when the input names none, which is what lets a caller read its own capabilities
     * without knowing its own id.
     *
     * @param array<mixed> $members
     */
    private function targetUser(array $members, int $callerId): int
    {
        if (!array_key_exists('user', $members)) {
            return $callerId;
        }

        $user = $members['user'];

        if (is_int($user) && $user > 0) {
            return $user;
        }

        // A REST query sends the id as digits, a JSON body may send it as a number, and
        // the schema vouches for both. Any other type means the capability ran without
        // validation, which is a fault and not a refusal of the caller's input.
        if (is_string($user) && preg_match('/^[1-9][0-9]*$/', $user) === 1) {
            return (int) $user;
        }

        throw new ProblemException('joos.internal');
    }

    /**
     * @param array<string, 'role'|'user'|'filter'> $capabilities
     * @return array{user: int, capabilities: array<string, 'role'|'user'|'filter'>|object}
     */
    private function answer(int $userId, array $capabilities): array
    {
        return [
            'user' => $userId,
            'capabilities' => $capabilities === [] ? (object) [] : $capabilities,
        ];
    }
}
