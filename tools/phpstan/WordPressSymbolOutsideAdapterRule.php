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
 * Fails when a WP_* or wp_* class, interface, function or constant is referenced
 * from a file outside the WordPress adapter namespace.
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

    public function __construct(private string $allowedNamespace)
    {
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

        if (str_contains($symbol, '\\') || preg_match(self::SYMBOL_PATTERN, $symbol) !== 1) {
            return null;
        }

        return $symbol;
    }
}
