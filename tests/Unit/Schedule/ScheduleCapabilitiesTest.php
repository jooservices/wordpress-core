<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Schedule\ScheduleCapabilities;
use PHPUnit\Framework\TestCase;

/**
 * schedule.create@v1, schedule.update@v1 and schedule.delete@v1 declare the same
 * policy as the read, and they are writes.
 */
final class ScheduleCapabilitiesTest extends TestCase
{
    public function testTheWritesRequireTheReadPolicyAndNameTheirSchemas(): void
    {
        $declared = [];

        foreach (ScheduleCapabilities::contracts() as $contract) {
            $declared[$contract->key->toString()] = [
                $contract->requiredPolicy->name,
                $contract->sideEffectClass,
                $contract->idempotencyRule,
                $contract->inputSchema->fileName,
                $contract->outputSchema->fileName,
            ];
        }

        self::assertSame(
            [
                'schedule.list@v1' => [
                    'manage_options',
                    SideEffectClass::PURE,
                    IdempotencyRule::IDEMPOTENT,
                    'schemas/schedule/list-input.json',
                    'schemas/schedule/list-output.json',
                ],
                'schedule.get@v1' => [
                    'manage_options',
                    SideEffectClass::PURE,
                    IdempotencyRule::IDEMPOTENT,
                    'schemas/schedule/get-input.json',
                    'schemas/schedule/get-output.json',
                ],
                'schedule.create@v1' => [
                    'manage_options',
                    SideEffectClass::LOCAL_WRITE,
                    IdempotencyRule::NONE,
                    'schemas/schedule/create-input.json',
                    'schemas/schedule/create-output.json',
                ],
                'schedule.update@v1' => [
                    'manage_options',
                    SideEffectClass::LOCAL_WRITE,
                    IdempotencyRule::IDEMPOTENT,
                    'schemas/schedule/update-input.json',
                    'schemas/schedule/update-output.json',
                ],
                'schedule.delete@v1' => [
                    'manage_options',
                    SideEffectClass::LOCAL_WRITE,
                    IdempotencyRule::NONE,
                    'schemas/schedule/delete-input.json',
                    'schemas/schedule/delete-output.json',
                ],
            ],
            $declared,
        );
    }
}
