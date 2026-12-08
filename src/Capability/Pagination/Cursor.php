<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pagination;

use JOOservices\Core\Error\ProblemException;

/**
 * The place a walk through a list stopped, as the caller sees it.
 *
 * It is opaque on purpose. A caller that could read it would start depending on what is
 * inside, and a caller that could write it would hand a list capability a position it
 * never issued. It is therefore signed with a key the site holds and bound to the
 * request it belongs to, so a cursor replayed against another request, another
 * capability or another filter is refused rather than silently answering the wrong page.
 *
 * The position itself is the last row's key, never an offset: an offset moves when a row
 * is inserted, so a walk that used one would skip or repeat rows.
 */
final readonly class Cursor
{
    private const VERSION = 'c1';

    public function __construct(public string $after)
    {
    }

    /**
     * The opaque string the caller is given.
     */
    public function encode(CursorSigner $signer, string $binding): string
    {
        $payload = self::VERSION . '.' . self::base64($this->after) . '.' . self::base64($binding);

        return $payload . '.' . self::base64($signer->sign($payload));
    }

    /**
     * The cursor a caller sent back, or a refusal.
     *
     * Every failure is the same refusal, because the difference between a cursor that was
     * tampered with and one that belongs to another request is not the caller's business
     * and telling them apart would help someone probing.
     */
    public static function decode(string $encoded, CursorSigner $signer, string $binding): self
    {
        $parts = explode('.', $encoded);

        if (count($parts) !== 4 || $parts[0] !== self::VERSION) {
            throw new ProblemException('joos.cursor.invalid');
        }

        [$version, $after, $bound, $signature] = $parts;
        $payload = $version . '.' . $after . '.' . $bound;

        if (!$signer->verify($payload, self::decode64($signature))) {
            throw new ProblemException('joos.cursor.invalid');
        }

        if (!hash_equals($binding, self::decode64($bound))) {
            throw new ProblemException('joos.cursor.invalid');
        }

        return new self(self::decode64($after));
    }

    private static function base64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function decode64(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }
}
