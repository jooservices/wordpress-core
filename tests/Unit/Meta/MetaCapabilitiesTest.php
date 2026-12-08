<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Meta\MetaCapabilities;
use JOOservices\Core\Meta\MetaDeleteHandler;
use JOOservices\Core\Meta\MetaGetHandler;
use JOOservices\Core\Meta\MetaListHandler;
use JOOservices\Core\Meta\MetaSetHandler;
use PHPUnit\Framework\TestCase;

/**
 * The four meta capabilities share one policy, and the list is the only one that
 * pages.
 */
final class MetaCapabilitiesTest extends TestCase
{
    public function testTheContractRequiresThePolicyAProtectedKeyDemands(): void
    {
        $contracts = MetaCapabilities::contracts();

        self::assertSame(
            ['meta.get@v1', 'meta.set@v1', 'meta.list@v1', 'meta.delete@v1'],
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

        self::assertCount(4, $contracts);
        $get = $contracts[0];
        $set = $contracts[1];
        $list = $contracts[2];
        $delete = $contracts[3];
        self::assertSame(SideEffectClass::PURE, $get->sideEffectClass);
        self::assertSame(SideEffectClass::LOCAL_WRITE, $set->sideEffectClass);
        self::assertSame(SideEffectClass::PURE, $list->sideEffectClass);
        self::assertSame(SideEffectClass::LOCAL_WRITE, $delete->sideEffectClass);
        self::assertSame(MetaGetHandler::class, $get->handler->serviceId);
        self::assertSame(MetaSetHandler::class, $set->handler->serviceId);
        self::assertSame(MetaListHandler::class, $list->handler->serviceId);
        self::assertSame(MetaDeleteHandler::class, $delete->handler->serviceId);
        self::assertSame('schemas/meta/get-input.json', $get->inputSchema->fileName);
        self::assertSame('schemas/meta/get-output.json', $get->outputSchema->fileName);
        self::assertSame('schemas/meta/set-input.json', $set->inputSchema->fileName);
        self::assertSame('schemas/meta/set-output.json', $set->outputSchema->fileName);
        self::assertSame('schemas/meta/list-input.json', $list->inputSchema->fileName);
        self::assertSame('schemas/meta/list-output.json', $list->outputSchema->fileName);
        self::assertSame('schemas/meta/delete-input.json', $delete->inputSchema->fileName);
        self::assertSame('schemas/meta/delete-output.json', $delete->outputSchema->fileName);
        self::assertNull($get->pagination);
        self::assertNull($set->pagination);
        self::assertNotNull($list->pagination);
        self::assertSame(50, $list->pagination->defaultSize);
        self::assertSame(200, $list->pagination->maximumSize);
        self::assertNull($delete->pagination);
    }
}
