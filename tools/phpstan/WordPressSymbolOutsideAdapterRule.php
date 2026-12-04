<?php

declare(strict_types=1);

namespace JOOservices\Core\Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Fails when a symbol WordPress declares is referenced from a file outside the
 * WordPress adapter namespace.
 *
 * The authority is the published WordPress API description: wordpress-symbols.php,
 * generated from php-stubs/wordpress-stubs, holds every function, class, interface,
 * trait and constant WordPress declares. A name prefix is not enough on its own,
 * because most of the API carries no wp_ prefix at all - add_action, get_option,
 * current_user_can, is_wp_error and the escaping and sanitising families among them.
 * The wp_ and WP_ prefixes stay as a fallback for symbols newer than the generated
 * list.
 *
 * Only names that resolve to the global namespace count: Vendor\Thing\WP_Thing is
 * not a WordPress symbol, WP_Post and \wp_insert_post() are. The rule is
 * self-contained (no Core class is used) so the directory can later ship in the
 * conformance kit; the allowed namespace is a constructor argument.
 *
 * @implements Rule<FileNode>
 */
final class WordPressSymbolOutsideAdapterRule implements Rule
{
    public const IDENTIFIER = 'joos.boundary.wordPressSymbol';

    private const SYMBOL_PATTERN = '/^wp_/i';

    /** @var array{functions: list<string>, classes: list<string>, constants: list<string>}|null */
    private ?array $declared = null;

    private string $symbolFile;

    /** @var list<string> */
    private array $allowedFiles;

    /**
     * @param list<string> $allowedFiles Absolute paths that may use WordPress directly.
     */
    public function __construct(
        private string $allowedNamespace,
        ?string $symbolFile = null,
        array $allowedFiles = [],
    ) {
        $this->symbolFile = $symbolFile ?? __DIR__ . '/wordpress-symbols.php';
        $this->allowedFiles = array_values(array_map(
            static fn (string $path): string => realpath($path) !== false ? (string) realpath($path) : $path,
            $allowedFiles,
        ));
    }

    /**
     * @return array{functions: list<string>, classes: list<string>, constants: list<string>}
     */
    private function declaredSymbols(): array
    {
        if ($this->declared === null) {
            /** @var array{functions: list<string>, classes: list<string>, constants: list<string>} $loaded */
            $loaded = is_file($this->symbolFile)
                ? require $this->symbolFile
                : ['functions' => [], 'classes' => [], 'constants' => []];
            $this->declared = [
                'functions' => array_fill_keys($loaded['functions'], true),
                'classes' => array_fill_keys($loaded['classes'], true),
                'constants' => array_fill_keys($loaded['constants'], true),
            ];
        }

        /** @var array{functions: list<string>, classes: list<string>, constants: list<string>} */
        return $this->declared;
    }

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $errors = [];

        if (in_array($scope->getFile(), $this->allowedFiles, true)) {
            return [];
        }

        foreach ($node->getNodes() as $statement) {
            $namespace = $statement instanceof Namespace_ ? ($statement->name?->toString() ?? '') : '';

            if ($this->isAllowed($namespace)) {
                continue;
            }

            $visitor = new class () extends NodeVisitorAbstract {
                /** @var list<Name> */
                public array $names = [];

                public function enterNode(Node $node): null
                {
                    if ($node instanceof Name) {
                        $this->names[] = $node;
                    }

                    return null;
                }
            };

            (new NodeTraverser($visitor))->traverse([$statement]);

            foreach ($visitor->names as $name) {
                $symbol = $this->wordPressSymbol($name);

                if ($symbol === null) {
                    continue;
                }

                $errors[] = RuleErrorBuilder::message(sprintf(
                    'WordPress symbol %s is referenced outside %s; reach WordPress through a port.',
                    $symbol,
                    $this->allowedNamespace,
                ))
                    ->identifier(self::IDENTIFIER)
                    ->line($name->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    private function isAllowed(string $namespace): bool
    {
        return $namespace === $this->allowedNamespace
            || str_starts_with($namespace, $this->allowedNamespace . '\\');
    }

    private function wordPressSymbol(Name $name): ?string
    {
        $symbol = ltrim($name->toString(), '\\');

        if (str_contains($symbol, '\\')) {
            return null;
        }

        $declared = $this->declaredSymbols();
        $lower = strtolower($symbol);

        if (
            isset($declared['functions'][$lower])
            || isset($declared['classes'][$lower])
            || isset($declared['constants'][$symbol])
            || preg_match(self::SYMBOL_PATTERN, $symbol) === 1
        ) {
            return $symbol;
        }

        return null;
    }
}
