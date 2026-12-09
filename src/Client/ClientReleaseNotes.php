<?php

declare(strict_types=1);

namespace JOOservices\Core\Client;

/**
 * What changed between two generated clients, as the release notes of a publish.
 *
 * A consumer upgrading has one question: which operations can I now call, which have
 * gone, and which take or answer something different. The generated module answers all
 * three, because it holds one method per capability and the types of its input and its
 * answer, so the notes are read from the two files rather than written by hand.
 */
final readonly class ClientReleaseNotes
{
    public function __construct(private string $before, private string $after)
    {
    }

    /**
     * The notes as Markdown: one section per kind of change, and a line saying nothing
     * changed when nothing did, because a release with no operation change is a release
     * of something else and the notes have to say so.
     */
    public function markdown(): string
    {
        $added = $this->added();
        $removed = $this->removed();
        $changed = $this->changed();

        if ($added === [] && $removed === [] && $changed === []) {
            return "No operation was added, removed or changed: the contract this client was generated from"
                . " is the same one.\n";
        }

        return self::section('Operations added', $added)
            . self::section('Operations removed', $removed)
            . self::section('Operations changed', $changed);
    }

    /**
     * The capability keys the new client offers and the old one did not.
     *
     * @return list<string>
     */
    public function added(): array
    {
        return self::missingFrom(self::operations($this->after), self::operations($this->before));
    }

    /**
     * @return list<string>
     */
    public function removed(): array
    {
        return self::missingFrom(self::operations($this->before), self::operations($this->after));
    }

    /**
     * The operations both clients offer whose input or answer is written differently.
     *
     * @return list<string>
     */
    public function changed(): array
    {
        $before = self::operations($this->before);
        $after = self::operations($this->after);
        $changed = [];

        foreach ($after as $capability => $types) {
            $was = $before[$capability] ?? null;

            if ($was === null || $was === $types) {
                continue;
            }

            $parts = [];

            if ($was['input'] !== $types['input']) {
                $parts[] = 'input';
            }

            if ($was['output'] !== $types['output']) {
                $parts[] = 'answer';
            }

            $changed[] = $capability . ' (' . implode(' and ', $parts) . ')';
        }

        return $changed;
    }

    /**
     * Every operation of one generated module: the capability it runs, and the text of
     * its two types. The text is the comparison, because a type that is written
     * differently is a type a consumer has to read again.
     *
     * @return array<string, array{input: string, output: string}>
     */
    private static function operations(string $client): array
    {
        $found = [];
        $matches = [];
        preg_match_all("/async (\\w+)\\(input: (\\w+)Input[\\s\\S]*?capability: '([^']+)'/", $client, $matches);

        foreach ($matches[3] as $index => $capability) {
            $name = $matches[2][$index] ?? '';
            $found[(string) $capability] = [
                'input' => self::typeOf($client, $name . 'Input'),
                'output' => self::typeOf($client, $name . 'Output'),
            ];
        }

        return $found;
    }

    /**
     * The text of one exported type, or an empty string when the module has no such
     * type: a type nobody declared is not the same as one that is empty.
     *
     * The end of the type is the first semicolon outside every brace, because the
     * members of an object each end in one too and stopping at the first would read a
     * type of ten members as a type of one.
     */
    private static function typeOf(string $client, string $name): string
    {
        $declaration = 'export type ' . $name . ' = ';
        $start = strpos($client, $declaration);

        if ($start === false) {
            return '';
        }

        $start += strlen($declaration);
        $depth = 0;
        $quoted = false;

        for ($at = $start; $at < strlen($client); ++$at) {
            $character = $client[$at];

            // A member name that is not an identifier is written in quotes, and a
            // setting or a meta key may hold any character at all: a brace or a
            // semicolon inside those quotes is text and not the end of anything.
            if ($quoted) {
                $quoted = $character !== "'";
                $at += $character === '\\' ? 1 : 0;

                continue;
            }

            if ($character === "'") {
                $quoted = true;

                continue;
            }

            if ($character === '{' || $character === '(' || $character === '[') {
                ++$depth;

                continue;
            }

            if ($character === '}' || $character === ')' || $character === ']') {
                --$depth;

                continue;
            }

            if ($character === ';' && $depth === 0) {
                return trim(substr($client, $start, $at - $start));
            }
        }

        return trim(substr($client, $start));
    }

    /**
     * @param array<string, array{input: string, output: string}> $these
     * @param array<string, array{input: string, output: string}> $those
     * @return list<string>
     */
    private static function missingFrom(array $these, array $those): array
    {
        $missing = [];

        foreach (array_keys($these) as $capability) {
            if (!array_key_exists($capability, $those)) {
                $missing[] = $capability;
            }
        }

        return $missing;
    }

    /**
     * @param list<string> $entries
     */
    private static function section(string $title, array $entries): string
    {
        if ($entries === []) {
            return '';
        }

        return '### ' . $title . "\n\n- " . implode("\n- ", $entries) . "\n\n";
    }
}
