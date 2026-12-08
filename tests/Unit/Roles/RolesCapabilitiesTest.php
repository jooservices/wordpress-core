<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Roles\RolesCapabilities;
use PHPUnit\Framework\TestCase;

final class RolesCapabilitiesTest extends TestCase
{
    public function testItDeclaresTheFourRoleOperationsEachWithItsPolicyAndSchemas(): void
    {
        $declared = [];

        foreach (RolesCapabilities::contracts() as $contract) {
            $declared[$contract->key->toString()] = [
                $contract->requiredPolicy->name,
                $contract->inputSchema->fileName,
                $contract->outputSchema->fileName,
            ];
        }

        self::assertSame(
            [
                'role.create@v1' => [
                    'promote_users',
                    'schemas/roles/create-input.json',
                    'schemas/roles/create-output.json',
                ],
                'role.get@v1' => [
                    'list_users',
                    'schemas/roles/get-input.json',
                    'schemas/roles/get-output.json',
                ],
                'role.update@v1' => [
                    'promote_users',
                    'schemas/roles/update-input.json',
                    'schemas/roles/update-output.json',
                ],
                'role.delete@v1' => [
                    'promote_users',
                    'schemas/roles/delete-input.json',
                    'schemas/roles/delete-output.json',
                ],
            ],
            $declared,
        );
    }
}
