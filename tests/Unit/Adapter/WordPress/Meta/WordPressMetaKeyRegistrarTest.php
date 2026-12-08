<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Meta;

use JOOservices\Core\Adapter\WordPress\Meta\WordPressMetaKeyRegistrar;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaKeyDeclaration;
use PHPUnit\Framework\TestCase;

/**
 * What WordPress is told about a declared key. register_meta is the one call that makes
 * a key registered, which is what meta.list reports and what WordPress's own filters see.
 */
final class WordPressMetaKeyRegistrarTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/meta-registration.php';
        $GLOBALS['joos_meta_registered'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['joos_meta_registration_refuses'], $GLOBALS['joos_meta_registered']);
    }

    public function testAC3ADeclaredKeyIsRegisteredWithItsTypeAndCardinality(): void
    {
        (new WordPressMetaKeyRegistrar())->register(
            new MetaKeyDeclaration('joos_priority', 'post', true, (object) ['type' => 'integer']),
        );

        self::assertSame(
            ['type' => 'integer', 'single' => true, 'show_in_rest' => false],
            get_registered_meta_keys('post')['joos_priority'] ?? null,
        );
    }

    public function testAMultiValueKeyIsRegisteredAsOne(): void
    {
        (new WordPressMetaKeyRegistrar())->register(
            new MetaKeyDeclaration('joos_tag', 'term', false, (object) ['type' => 'string']),
        );

        self::assertFalse(self::registered('term', 'joos_tag')['single'] ?? null);
    }

    public function testAKeyIsNeverShownInWordPressOwnRest(): void
    {
        // Core's capabilities are the read and write surface; a second one would answer
        // without the policy and the audit this one carries.
        (new WordPressMetaKeyRegistrar())->register(
            new MetaKeyDeclaration('joos_priority', 'post', true, (object) ['type' => 'integer']),
        );

        self::assertFalse(self::registered('post', 'joos_priority')['show_in_rest'] ?? null);
    }

    public function testASchemaWithNoTypeWordPressKnowsIsStoredAsAString(): void
    {
        // register_meta takes one of six names, and the schema is what really constrains
        // the value, so anything else is stored as WordPress's own default.
        foreach ([(object) [], (object) ['type' => ['integer', 'null']], (object) ['type' => 'any']] as $schema) {
            $GLOBALS['joos_meta_registered'] = [];
            (new WordPressMetaKeyRegistrar())->register(
                new MetaKeyDeclaration('joos_priority', 'post', true, $schema),
            );

            self::assertSame('string', self::registered('post', 'joos_priority')['type'] ?? null);
        }
    }

    public function testARefusedRegistrationIsAFault(): void
    {
        $GLOBALS['joos_meta_registration_refuses'] = true;

        $this->expectException(ProblemException::class);

        (new WordPressMetaKeyRegistrar())->register(
            new MetaKeyDeclaration('joos_priority', 'post', true, (object) ['type' => 'integer']),
        );
    }

    /**
     * What WordPress holds for one key.
     *
     * @return array<string, mixed>
     */
    private static function registered(string $objectType, string $key): array
    {
        $arguments = get_registered_meta_keys($objectType)[$key] ?? null;
        self::assertIsArray($arguments);

        /** @var array<string, mixed> $arguments */
        return $arguments;
    }
}
