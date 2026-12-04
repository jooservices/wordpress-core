<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tools\PHPStan;

use JOOservices\Core\Tools\PHPStan\WordPressSymbolOutsideAdapterRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<WordPressSymbolOutsideAdapterRule>
 */
final class WordPressSymbolOutsideAdapterRuleTest extends RuleTestCase
{
    private const ALLOWED = 'JOOservices\Core\Adapter\WordPress';

    public static function setUpBeforeClass(): void
    {
        // tools/ is not autoloaded by Composer; the rule is a standalone file.
        require_once dirname(__DIR__, 4) . '/tools/phpstan/WordPressSymbolOutsideAdapterRule.php';

        parent::setUpBeforeClass();
    }

    protected function getRule(): Rule
    {
        return new WordPressSymbolOutsideAdapterRule(self::ALLOWED);
    }

    private static function message(string $symbol): string
    {
        return sprintf(
            'WordPress symbol %s is referenced outside %s; reach WordPress through a port.',
            $symbol,
            self::ALLOWED,
        );
    }

    public function testWordPressFunctionsWithoutTheWpPrefixAreReported(): void
    {
        // Most of the WordPress API carries no wp_ prefix. A rule that matched the
        // prefix alone would let these five through, which is the whole boundary.
        $this->analyse([__DIR__ . '/data/unprefixed-api.php'], [
            [self::message('add_action'), 9],
            [self::message('get_option'), 10],
            [self::message('current_user_can'), 11],
            [self::message('sanitize_text_field'), 12],
            [self::message('is_wp_error'), 13],
        ]);
    }

    public function testAC1EveryWordPressSymbolOutsideTheAdapterIsReportedWithItsLine(): void
    {
        $this->analyse([__DIR__ . '/data/outside-adapter.php'], [
            [self::message('WP_Error'), 8],
            [self::message('WP_Post'), 9],
            [self::message('WP_Query'), 11],
            [self::message('WP_Post'), 13],
            [self::message('wp_insert_post'), 15],
            [self::message('wp_mail'), 16],
            [self::message('WP_DEBUG'), 17],
            [self::message('WP_Error'), 18],
        ]);
    }

    public function testAC1TheAdapterNamespaceAndItsChildrenMayReferenceWordPress(): void
    {
        $this->analyse([
            __DIR__ . '/data/inside-adapter.php',
            __DIR__ . '/data/adapter-root.php',
        ], []);
    }

    public function testAC1ANamespaceThatOnlyStartsLikeTheAdapterIsNotTheAdapter(): void
    {
        $this->analyse([__DIR__ . '/data/lookalike-adapter.php'], [
            [self::message('wp_insert_post'), 11],
        ]);
    }

    public function testAC1CodeInTheGlobalNamespaceIsOutsideTheAdapter(): void
    {
        $this->analyse([__DIR__ . '/data/global-namespace.php'], [
            [self::message('wp_insert_post'), 5],
        ]);
    }

    public function testAC1EachNamespaceBlockInOneFileIsJudgedOnItsOwn(): void
    {
        $this->analyse([__DIR__ . '/data/mixed-namespaces.php'], [
            [self::message('wp_insert_post'), 15],
        ]);
    }
}
