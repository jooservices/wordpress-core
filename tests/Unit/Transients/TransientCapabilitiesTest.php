<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Transients;

use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Transients\TransientCapabilities;
use JOOservices\Core\Transients\TransientDeleteHandler;
use JOOservices\Core\Transients\TransientGetHandler;
use JOOservices\Core\Transients\TransientSetHandler;
use PHPUnit\Framework\TestCase;

/**
 * transient.get@v1, transient.set@v1 and transient.delete@v1 are one read, one
 * lifetime-carrying write and one removal, all gated by manage_options.
 */
final class TransientCapabilitiesTest extends TestCase
{
    public function testTheContractsDeclareTheThreeOperationsAndTheirHandlers(): void
    {
        $contracts = TransientCapabilities::contracts();

        self::assertSame(
            ['transient.get@v1', 'transient.set@v1', 'transient.delete@v1'],
            array_map(static fn ($contract): string => $contract->key->toString(), $contracts),
        );

        self::assertCount(3, $contracts);
        [$get, $set, $delete] = $contracts;

        self::assertSame(TransientGetHandler::class, $get->handler->serviceId);
        self::assertSame(TransientSetHandler::class, $set->handler->serviceId);
        self::assertSame(TransientDeleteHandler::class, $delete->handler->serviceId);

        self::assertSame(SideEffectClass::PURE, $get->sideEffectClass);
        self::assertSame(SideEffectClass::LOCAL_WRITE, $set->sideEffectClass);
        self::assertSame(SideEffectClass::LOCAL_WRITE, $delete->sideEffectClass);

        self::assertSame('schemas/transients/get-input.json', $get->inputSchema->fileName);
        self::assertSame('schemas/transients/get-output.json', $get->outputSchema->fileName);
        self::assertSame('schemas/transients/set-input.json', $set->inputSchema->fileName);
        self::assertSame('schemas/transients/set-output.json', $set->outputSchema->fileName);
        self::assertSame('schemas/transients/delete-input.json', $delete->inputSchema->fileName);
        self::assertSame('schemas/transients/delete-output.json', $delete->outputSchema->fileName);
    }

    public function testEveryContractSharesThePolicyAndExposureTheAreaDemands(): void
    {
        foreach (TransientCapabilities::contracts() as $contract) {
            self::assertSame('manage_options', $contract->requiredPolicy->name);
            self::assertSame(TransactionMode::NONE, $contract->transactionMode);
            self::assertSame(IdempotencyRule::IDEMPOTENT, $contract->idempotencyRule);
            self::assertTrue($contract->exposure->rest);
            self::assertTrue($contract->exposure->abilities->enabled);
            self::assertTrue($contract->exposure->abilities->showInRest);
            self::assertTrue($contract->exposure->wpCli);
        }
    }
}
