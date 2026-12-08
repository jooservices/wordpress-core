<?php

declare(strict_types=1);

namespace JOOservices\Core\Audit;

/**
 * Removes secrets from anything Core is about to keep or show.
 *
 * Redaction happens where a value is written, not in a filter further along, because
 * an audit row that records a secret is worse than no audit at all: the trail becomes
 * the place the secret is easiest to find, and it outlives the request that carried it.
 *
 * Two rules decide, and either is enough. A member whose name says it holds a secret is
 * redacted whatever it contains, because a field called password is a password even when
 * its value looks harmless. A value that is shaped like a credential is redacted whatever
 * it is called, because the name a caller chose is not a guarantee.
 */
final readonly class Redactor
{
    public const PLACEHOLDER = '[redacted]';

    /**
     * Substrings of a member name that make its value a secret. Matched case-insensitively
     * anywhere in the name, so api_key, X-Api-Key and refreshToken are all covered.
     *
     * @var list<string>
     */
    private const SECRET_NAMES = [
        'password', 'passwd', 'secret', 'token', 'apikey', 'api_key', 'authorization',
        'auth', 'credential', 'private_key', 'privatekey', 'session', 'cookie', 'nonce',
        'signature', 'salt', 'hash',
    ];

    /**
     * Credentials by shape, as fragments without anchors so the same rule can judge a
     * whole value or find one inside a sentence.
     *
     * There is deliberately no rule for "a long opaque string": a request id, a content
     * hash and a base64 payload all match such a rule, so it would hide the very values
     * an audit trail exists to carry while catching nothing a named rule misses.
     *
     * @var list<string>
     */
    private const SECRET_SHAPES = [
        'Bearer\s+\S+',
        'Basic\s+[A-Za-z0-9+\/=]{8,}',
        'ey[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]*',
        '[A-Za-z0-9]{4}(?:\s[A-Za-z0-9]{4}){5}',
    ];

    public function redact(mixed $value, string $name = ''): mixed
    {
        if (self::nameIsSecret($name)) {
            return self::PLACEHOLDER;
        }

        if (is_array($value)) {
            $redacted = [];

            foreach ($value as $key => $member) {
                $redacted[$key] = $this->redact($member, is_string($key) ? $key : '');
            }

            return $redacted;
        }

        if ($value instanceof \stdClass) {
            $redacted = new \stdClass();

            foreach (get_object_vars($value) as $key => $member) {
                $redacted->{$key} = $this->redact($member, $key);
            }

            return $redacted;
        }

        return is_string($value) && self::valueIsSecret($value) ? self::PLACEHOLDER : $value;
    }

    /**
     * The same rules over free text, for a message that was never structured: a log line
     * or an exception message that quoted what it was given.
     */
    public function redactText(string $text): string
    {
        foreach (self::SECRET_SHAPES as $shape) {
            $text = (string) preg_replace('/' . $shape . '/iu', self::PLACEHOLDER, $text);
        }

        return $text;
    }

    /**
     * A request path with its query string redacted.
     *
     * A query is a list of named values, so the name rule applies to it exactly as it
     * applies to a body: ?api_key=abc is a secret whatever the value looks like. The
     * value rules still run on what is left, because a credential can arrive under an
     * innocent name, and percent-encoding hides the shapes from a plain text scan.
     */
    public function redactUrl(string $url): string
    {
        $mark = strpos($url, '?');

        if ($mark === false) {
            return $this->redactText($url);
        }

        $path = substr($url, 0, $mark);
        $pairs = explode('&', substr($url, $mark + 1));
        $redacted = [];

        foreach ($pairs as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, null);
            $decoded = $value === null ? null : urldecode($value);

            if ($value === null) {
                $redacted[] = $this->redactText($pair);
                continue;
            }

            $redacted[] = $name . '=' . (
                self::nameIsSecret(urldecode((string) $name)) || self::valueIsSecret((string) $decoded)
                    ? self::PLACEHOLDER
                    : $value
            );
        }

        return $this->redactText($path) . '?' . implode('&', $redacted);
    }

    private static function nameIsSecret(string $name): bool
    {
        if ($name === '') {
            return false;
        }

        $normalised = strtolower($name);

        foreach (self::SECRET_NAMES as $needle) {
            if (str_contains($normalised, $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function valueIsSecret(string $value): bool
    {
        foreach (self::SECRET_SHAPES as $shape) {
            if (preg_match('/\A' . $shape . '\z/iu', $value) === 1) {
                return true;
            }
        }

        return false;
    }
}
