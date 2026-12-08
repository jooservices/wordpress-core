<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cache;

use JOOservices\Core\Cache\CacheCapabilities;
use JOOservices\Core\Cache\CacheDeleteHandler;
use JOOservices\Core\Cache\CacheFlushHandler;
use JOOservices\Core\Cache\CacheGetHandler;
use JOOservices\Core\Cache\CacheSetHandler;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use PHPUnit\Framework\TestCase;

/**
 * cache.get@v1, cache.set@v1, cache.delete@v1 and cache.flush@v1 are one read, one
 * write, one removal and one flush, gated by the policy each contract declares.
 */
final class CacheCapabilitiesTest extends TestCase
{
    public function testTheContractsDeclareTheirHandlersSchemasAndPolicies(): void
    {
        $contracts = CacheCapabilities::contracts();

        self::assertSame(
            ['cache.get@v1', 'cache.set@v1', 'cache.delete@v1', 'cache.flush@v1'],
            array_map(static fn ($contract): string => $contract->key->toString(), $contracts),
        );
        self::assertCount(4, $contracts);

        $get = $contracts[0];
        $set = $contracts[1];
        $delete = $contracts[2];
        $flush = $contracts[3];

        self::assertSame(CacheGetHandler::class, $get->handler->serviceId);
        self::assertSame(CacheSetHandler::class, $set->handler->serviceId);
        self::assertSame(CacheDeleteHandler::class, $delete->handler->serviceId);
        self::assertSame(CacheFlushHandler::class, $flush->handler->serviceId);

        self::assertSame('schemas/cache/get-input.json', $get->inputSchema->fileName);
        self::assertSame('schemas/cache/get-output.json', $get->outputSchema->fileName);
        self::assertSame('schemas/cache/set-input.json', $set->inputSchema->fileName);
        self::assertSame('schemas/cache/set-output.json', $set->outputSchema->fileName);
        self::assertSame('schemas/cache/delete-input.json', $delete->inputSchema->fileName);
        self::assertSame('schemas/cache/delete-output.json', $delete->outputSchema->fileName);
        self::assertSame('schemas/cache/flush-input.json', $flush->inputSchema->fileName);
        self::assertSame('schemas/cache/flush-output.json', $flush->outputSchema->fileName);

        self::assertSame(CacheCapabilities::READ_POLICY, $get->requiredPolicy->name);
        self::assertSame(CacheCapabilities::WRITE_POLICY, $set->requiredPolicy->name);
        self::assertSame(CacheCapabilities::WRITE_POLICY, $delete->requiredPolicy->name);
        self::assertSame(CacheCapabilities::WRITE_POLICY, $flush->requiredPolicy->name);

        self::assertSame(SideEffectClass::PURE, $get->sideEffectClass);
        self::assertSame(SideEffectClass::LOCAL_WRITE, $set->sideEffectClass);
        self::assertSame(SideEffectClass::LOCAL_WRITE, $delete->sideEffectClass);
        self::assertSame(SideEffectClass::LOCAL_WRITE, $flush->sideEffectClass);

        // A flush is the one cache operation that is not idempotent: repeating it is a
        // second emptying of a group that has refilled, not the same request answered twice.
        self::assertSame(IdempotencyRule::NONE, $flush->idempotencyRule);

        foreach ([$get, $set, $delete] as $repeatable) {
            self::assertSame(IdempotencyRule::IDEMPOTENT, $repeatable->idempotencyRule);
        }

        foreach ($contracts as $contract) {
            self::assertSame(TransactionMode::NONE, $contract->transactionMode);
            self::assertTrue($contract->exposure->rest);
            self::assertTrue($contract->exposure->abilities->enabled);
            self::assertTrue($contract->exposure->abilities->showInRest);
            self::assertTrue($contract->exposure->wpCli);
        }
    }
}
