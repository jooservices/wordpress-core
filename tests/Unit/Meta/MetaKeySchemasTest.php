<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Meta\MetaKeyDeclaration;
use JOOservices\Core\Meta\MetaKeySchemas;
use PHPUnit\Framework\TestCase;

/**
 * What the validation stage reads when it judges a meta value.
 */
final class MetaKeySchemasTest extends TestCase
{
    public function testAC1ADeclaredKeyIsFoundByItsObjectTypeAndKey(): void
    {
        $schemas = new MetaKeySchemas();
        $schema = (object) ['type' => 'integer'];
        $schemas->register(new MetaKeyDeclaration('joos_priority', 'post', true, $schema));

        self::assertSame($schema, $schemas->schemaFor('post', 'joos_priority'));
    }

    public function testTheSameKeyOnAnotherObjectTypeIsAnotherDeclaration(): void
    {
        // post/colour and term/colour are two keys, and a value written to one must not
        // be judged by the other's schema.
        $schemas = new MetaKeySchemas();
        $post = (object) ['type' => 'integer'];
        $term = (object) ['type' => 'string'];
        $schemas->register(new MetaKeyDeclaration('colour', 'post', true, $post));
        $schemas->register(new MetaKeyDeclaration('colour', 'term', true, $term));

        self::assertSame($post, $schemas->schemaFor('post', 'colour'));
        self::assertSame($term, $schemas->schemaFor('term', 'colour'));
    }

    public function testAKeyNobodyDeclaredHasNoSchema(): void
    {
        $schemas = new MetaKeySchemas();

        self::assertNull($schemas->schemaFor('post', 'colour'));
        self::assertSame([], $schemas->declarations());
    }

    public function testEveryDeclarationIsWalkableSoTheBootCanRegisterThemAll(): void
    {
        $schemas = new MetaKeySchemas();
        $first = new MetaKeyDeclaration('joos_priority', 'post', true, (object) ['type' => 'integer']);
        $second = new MetaKeyDeclaration('joos_owner', 'term', false, (object) ['type' => 'string']);
        $schemas->register($first);
        $schemas->register($second);

        self::assertSame([$first, $second], $schemas->declarations());
    }
}
