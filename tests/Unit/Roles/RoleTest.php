<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Roles\Role;
use PHPUnit\Framework\TestCase;

final class RoleTest extends TestCase
{
    public function testItAnswersItsCapabilityMapWithTheDenialsKept(): void
    {
        $role = new Role('editor_lite', 'Editor Lite', ['edit_posts' => true, 'publish_posts' => false]);

        self::assertSame(
            [
                'slug' => 'editor_lite',
                'name' => 'Editor Lite',
                'capabilities' => ['edit_posts' => true, 'publish_posts' => false],
            ],
            $role->toArray(),
        );
    }

    public function testARoleWithoutCapabilitiesAnswersAnObjectAndNotAList(): void
    {
        $answer = (new Role('bare', 'Bare', []))->toArray();

        self::assertEquals((object) [], $answer['capabilities']);
        self::assertSame('{"slug":"bare","name":"Bare","capabilities":{}}', json_encode($answer));
    }
}
