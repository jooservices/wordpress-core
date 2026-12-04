<?php

declare(strict_types=1);

namespace JOOservices\Core\Spike\PrefixedTree;

/**
 * Lines a PHP engine writes when a notice, warning, deprecation or fatal is displayed.
 * Admin copy that merely starts with "Warning:" is left out: a PHP diagnostic names a file and a line.
 *
 * @return list<string>
 */
function php_diagnostics(string $text): array
{
    $patterns = [
        '/<b>(?:Notice|Warning|Deprecated|Fatal error|Parse error)<\/b>:.*on line <b>\d+<\/b>/',
        '/(?<![A-Za-z])(?:Notice|Warning|Deprecated|Fatal error|Parse error): .* in \/\S+ on line \d+/',
        '/PHP (?:Notice|Warning|Deprecated|Fatal error|Parse error):[^\n]*/',
        '/Cannot redeclare [^\n]*/',
        '/Cannot declare class [^\n]*/',
    ];
    $found = [];

    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $text, $matches) !== false) {
            foreach ($matches[0] as $match) {
                $found[] = trim($match);
            }
        }
    }

    return array_values(array_unique($found));
}
