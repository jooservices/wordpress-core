<?php

declare(strict_types=1);

namespace JOOservices\Core\Tokens;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Registry\UnknownCapabilityException;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\TokenAuthenticator;
use JOOservices\Core\Identity\TokenScope;
use JOOservices\Core\Persistence\Repository\TokenRepository;

/**
 * token.issue@v1: a token for the caller's own account, scoped to the capabilities it
 * names.
 *
 * Three rules shape this. The token is answered once and stored only as a hash, so a
 * stolen database holds nothing usable and a lost token is replaced rather than read
 * back. The account is the caller's own: a token that could be issued for somebody else
 * would be a way to hand on an account rather than to scope one. And every capability in
 * the scope has to be one this installation registers, because a token naming an
 * operation that does not exist is a token nobody can explain.
 *
 * A caller that presented a token issues inside that token's scope. Without that rule a
 * token holding nothing but token.issue@v1 could mint one holding everything its account
 * may do, which would make every scope exactly as narrow as the account.
 */
final readonly class TokenIssueHandler implements CapabilityHandler
{
    /** Bytes of randomness in a token, which is 64 characters of hexadecimal. */
    private const BYTES = 32;

    public function __construct(
        private TokenRepository $tokens,
        private CapabilityRegistry $registry,
        private CallerUnderWay $caller,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        $actor = $this->caller->actor();

        // The pipeline resolves the caller before a handler runs, so a handler reached
        // without one is a dispatch that skipped authentication.
        if ($actor === null || $actor->isAnonymous()) {
            throw new ProblemException('joos.forbidden');
        }

        $members = is_array($input) ? $input : [];
        $scope = $this->scope($members['capabilities'] ?? null);
        self::withinTheCallersOwnScope($scope, $actor);
        $label = is_string($members['label'] ?? null) ? $members['label'] : '';
        $expiresAt = self::expiry($members['expires_in_days'] ?? null);
        $plaintext = bin2hex(random_bytes(self::BYTES));

        $stored = $this->tokens->create(
            TokenAuthenticator::hash($plaintext),
            $label,
            $actor->id,
            $scope->toJson(),
            $expiresAt ?? '',
        );

        // The hash of 32 random bytes colliding with a stored one is not a case a caller
        // can produce; a write that did not store is a fault of the site, not a refusal.
        if (!$stored) {
            throw new ProblemException('joos.internal');
        }

        $row = $this->tokens->findByHash(TokenAuthenticator::hash($plaintext));
        $id = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!is_int($id)) {
            throw new ProblemException('joos.internal');
        }

        return [
            'id' => $id,
            'token' => $plaintext,
            'label' => $label,
            'capabilities' => $scope->capabilities,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * The scope the caller asked for, refused field by field when a capability is not one
     * this installation registers.
     */
    private function scope(mixed $capabilities): TokenScope
    {
        $asked = is_array($capabilities) ? $capabilities : [];
        $names = [];
        $errors = [];

        foreach ($asked as $index => $capability) {
            $pointer = '/capabilities/' . (is_int($index) ? $index : 0);

            if (!is_string($capability)) {
                $errors[] = new FieldError($pointer, 'invalid', 'A capability key is a string.');

                continue;
            }

            $error = $this->unknown($capability);

            if ($error !== null) {
                $errors[] = new FieldError($pointer, 'invalid', $error);

                continue;
            }

            $names[] = $capability;
        }

        if ($errors !== []) {
            throw ProblemException::validation($errors);
        }

        try {
            return new TokenScope($names);
        } catch (InvalidArgumentException) {
            throw ProblemException::validation([
                new FieldError('/capabilities', 'invalid', 'A token names at least one capability.'),
            ]);
        }
    }

    /**
     * A token hands on what it holds and never more, so a caller that authenticated with
     * one issues inside its scope. A caller that proved its identity another way — an
     * application password, the cookie, WP-CLI — holds the account itself, and what it
     * may hand out is bounded by the account's own rights, which the policy stage asks
     * WordPress about on every call the token makes.
     */
    private static function withinTheCallersOwnScope(TokenScope $scope, Actor $actor): void
    {
        $held = $actor->scope;

        if ($held === null) {
            return;
        }

        $beyond = [];

        foreach ($scope->capabilities as $capability) {
            if (!$held->allows(CapabilityKey::fromString($capability))) {
                $beyond[] = $capability;
            }
        }

        if ($beyond === []) {
            return;
        }

        throw new ProblemException('joos.token.out_of_scope', [
            new FieldError(
                '/capabilities',
                'out_of_scope',
                'This token may not hand on ' . implode(', ', $beyond) . '.',
            ),
        ]);
    }

    /**
     * Why a capability cannot be in a scope, or null when it can.
     */
    private function unknown(string $capability): ?string
    {
        try {
            $this->registry->resolve(CapabilityKey::fromString($capability));
        } catch (InvalidArgumentException) {
            return 'A capability key is written name@vN.';
        } catch (UnknownCapabilityException) {
            return 'This installation registers no such capability.';
        }

        return null;
    }

    /**
     * When the token stops working, in UTC, or null when it does not expire. The window
     * is counted from now, because a caller asking for thirty days means thirty days
     * from the moment it asked.
     */
    private static function expiry(mixed $days): ?string
    {
        $window = filter_var($days, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!is_int($window)) {
            return null;
        }

        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('+' . $window . ' days')
            ->format('Y-m-d H:i:s');
    }
}
