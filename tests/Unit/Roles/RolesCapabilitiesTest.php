<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Roles\CapabilityChangeHandler;
use JOOservices\Core\Roles\RolesCapabilities;
use PHPUnit\Framework\TestCase;

final class RolesCapabilitiesTest extends TestCase
{
    public function testItDeclaresTheRoleAndCapabilityOperationsEachWithItsPolicyAndSchemas(): void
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
                'capability.grant@v1' => [
                    'promote_users',
                    'schemas/capability/change-input.json',
                    'schemas/capability/change-output.json',
                ],
                'capability.revoke@v1' => [
                    'promote_users',
                    'schemas/capability/change-input.json',
                    'schemas/capability/change-output.json',
                ],
                'capability.effective@v1' => [
                    // read, not list_users: a caller may always ask what it can do
                    // itself, and the handler asks for list_users only when the answer
                    // is about somebody else.
                    'read',
                    'schemas/capability/effective-input.json',
                    'schemas/capability/effective-output.json',
                ],
            ],
            $declared,
        );
    }

    public function testTheTwoCapabilityOperationsNameDifferentHandlerServices(): void
    {
        $handlers = [];

        foreach (RolesCapabilities::contracts() as $contract) {
            $handlers[$contract->key->toString()] = $contract->handler->serviceId;
        }

        // One class, two services: the direction is wired in, not read from the input,
        // so nothing a caller sends can turn a revoke into a grant.
        self::assertSame(
            CapabilityChangeHandler::class . '.grant',
            $handlers['capability.grant@v1'],
        );
        self::assertSame(
            CapabilityChangeHandler::class . '.revoke',
            $handlers['capability.revoke@v1'],
        );
    }
}
