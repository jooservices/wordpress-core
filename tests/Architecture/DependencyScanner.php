<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Architecture;

use PhpToken;

/**
 * Lists the JOOservices\Core classes a PHP source file refers to, with the line of
 * each reference, by reading its tokens. It needs no autoloading and no parser
 * package, so the architecture suite runs without WordPress and without any class
 * under test being loadable.
 *
 * Names are resolved the way PHP resolves them: a fully qualified name as written,
 * a qualified or unqualified name through the file's imports, then against the
 * file's namespace. Every import counts as a reference, used or not.
 */
final class DependencyScanner
{
    public const ROOT = 'JOOservices\\Core\\';

    /**
     * @return array{namespace: string, references: list<array{name: string, line: int}>}
     */
    public static function scan(string $source): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($source),
            static fn (PhpToken $token): bool => !$token->isIgnorable(),
        ));

        $namespace = '';
        $aliases = [];
        $raw = [];
        $imports = [];

        foreach ($tokens as $index => $token) {
            if ($token->is(T_NAMESPACE)) {
                $namespace = self::nameAfter($tokens, $index);
                continue;
            }

            if ($token->is(T_USE) && !self::closureUse($tokens, $index)) {
                foreach (self::imports($tokens, $index) as $alias => $name) {
                    $aliases[$alias] = $name;
                    $imports[] = ['name' => $name, 'line' => $token->line];
                }
                continue;
            }

            if ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && !self::declaration($tokens, $index)) {
                $raw[] = $token;
            }
        }

        $references = $imports;

        foreach ($raw as $token) {
            $references[] = ['name' => self::resolve($token->text, $namespace, $aliases), 'line' => $token->line];
        }

        return [
            'namespace' => $namespace,
            'references' => array_values(array_filter(
                $references,
                static fn (array $reference): bool => str_starts_with($reference['name'], self::ROOT),
            )),
        ];
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private static function nameAfter(array $tokens, int $index): string
    {
        $next = $tokens[$index + 1];

        return $next->is([T_STRING, T_NAME_QUALIFIED]) ? $next->text : '';
    }

    /**
     * A closure's `use ($x)` is not an import.
     *
     * @param list<PhpToken> $tokens
     */
    private static function closureUse(array $tokens, int $index): bool
    {
        return $tokens[$index - 1]->text === ')';
    }

    /**
     * The name in `namespace Foo\Bar;` is a declaration, not a reference.
     *
     * @param list<PhpToken> $tokens
     */
    private static function declaration(array $tokens, int $index): bool
    {
        return $tokens[$index - 1]->is(T_NAMESPACE);
    }

    /**
     * Reads `use A\B;`, `use A\B as C;`, `use A\{B, C as D};` and `use function`/`use const`,
     * returning alias => fully qualified name.
     *
     * @param list<PhpToken> $tokens
     * @return array<string, string>
     */
    private static function imports(array $tokens, int $index): array
    {
        $imports = [];
        $prefix = '';
        $name = '';
        $alias = null;
        $expectAlias = false;

        for ($cursor = $index + 1; $cursor < count($tokens); $cursor++) {
            $token = $tokens[$cursor];

            if ($token->is([T_FUNCTION, T_CONST])) {
                continue;
            }

            if ($token->is(T_AS)) {
                $expectAlias = true;
                continue;
            }

            if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                if ($expectAlias) {
                    $alias = $token->text;
                    $expectAlias = false;
                    continue;
                }

                $name = ltrim($token->text, '\\');
                continue;
            }

            if ($token->text === '{') {
                $prefix = rtrim($name, '\\') . '\\';
                $name = '';
                continue;
            }

            if ($token->text === ',' || $token->text === '}' || $token->text === ';') {
                if ($name !== '') {
                    $full = $prefix . $name;
                    $imports[$alias ?? self::lastSegment($full)] = $full;
                }

                $name = '';
                $alias = null;

                if ($token->text === ';') {
                    break;
                }
            }
        }

        return $imports;
    }

    private static function lastSegment(string $name): string
    {
        $position = strrpos($name, '\\');

        return $position === false ? $name : substr($name, $position + 1);
    }

    /**
     * @param array<string, string> $aliases
     */
    private static function resolve(string $name, string $namespace, array $aliases): string
    {
        if ($name[0] === '\\') {
            return substr($name, 1);
        }

        $separator = strpos($name, '\\');
        $first = $separator === false ? $name : substr($name, 0, $separator);

        if (isset($aliases[$first])) {
            return $aliases[$first] . substr($name, strlen($first));
        }

        return ($namespace === '' ? '' : $namespace . '\\') . $name;
    }
}
