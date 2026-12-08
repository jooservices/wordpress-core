<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Meta\MetaCapabilities;
use JOOservices\Core\Meta\MetaGetHandler;
use JOOservices\Core\Meta\MetaSetHandler;
use PHPUnit\Framework\TestCase;

/**
 * meta.get@v1 and meta.set@v1 are one read and one write, gated by the same policy
 * a protected key requires.
 */
final class MetaCapabilitiesTest extends TestCase
{
    public function testTheContractRequiresThePolicyAProtectedKeyDemands(): void
    {
        $contracts = MetaCapabilities::contracts();

        self::assertSame(
            ['meta.get@v1', 'meta.set@v1'],
            array_map(static fn ($contract): string => $contract->key->toString(), $contracts),
        );

        foreach ($contracts as $contract) {
            self::assertSame(MetaCapabilities::PROTECTED_KEY_POLICY, $contract->requiredPolicy->name);
            self::assertSame(TransactionMode::NONE, $contract->transactionMode);
            self::assertSame(IdempotencyRule::IDEMPOTENT, $contract->idempotencyRule);
            self::assertTrue($contract->exposure->rest);
            self::assertTrue($contract->exposure->abilities->enabled);
            self::assertTrue($contract->exposure->abilities->showInRest);
            self::assertTrue($contract->exposure->wpCli);
        }

        self::assertCount(2, $contracts);
        $get = $contracts[0];
        $set = $contracts[1];
        self::assertSame(SideEffectClass::PURE, $get->sideEffectClass);
        self::assertSame(SideEffectClass::LOCAL_WRITE, $set->sideEffectClass);
        self::assertSame(MetaGetHandler::class, $get->handler->serviceId);
        self::assertSame(MetaSetHandler::class, $set->handler->serviceId);
        self::assertSame('schemas/meta/get-input.json', $get->inputSchema->fileName);
        self::assertSame('schemas/meta/get-output.json', $get->outputSchema->fileName);
        self::assertSame('schemas/meta/set-input.json', $set->inputSchema->fileName);
        self::assertSame('schemas/meta/set-output.json', $set->outputSchema->fileName);
    }
}
