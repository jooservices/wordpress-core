<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Rest;

use JOOservices\Core\Adapter\WordPress\Rest\CapabilityRoute;
use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CapabilityRouteTest extends TestCase
{
    /**
     * @return array<string, array{SideEffectClass, IdempotencyRule, string}>
     */
    public static function methods(): array
    {
        return [
            'pure is readable' => [SideEffectClass::PURE, IdempotencyRule::NONE, 'GET'],
            'site writes are created' => [SideEffectClass::LOCAL_WRITE, IdempotencyRule::IDEMPOTENT, 'POST'],
            'external idempotent effects are deletable' => [
                SideEffectClass::EXTERNAL,
                IdempotencyRule::IDEMPOTENT,
                'DELETE',
            ],
            'mixed idempotent effects are deletable' => [
                SideEffectClass::MIXED,
                IdempotencyRule::IDEMPOTENT,
                'DELETE',
            ],
            'non-idempotent external effects are created' => [
                SideEffectClass::EXTERNAL,
                IdempotencyRule::KEY_REQUIRED,
                'POST',
            ],
            'non-idempotent mixed effects are created' => [
                SideEffectClass::MIXED,
                IdempotencyRule::NONE,
                'POST',
            ],
        ];
    }

    #[DataProvider('methods')]
    public function testTheMethodFollowsTheContractEffectAndIdempotency(
        SideEffectClass $effect,
        IdempotencyRule $idempotency,
        string $expected,
    ): void {
        $contract = $this->contract('reports.summary@v1', $effect, $idempotency);

        self::assertSame($expected, CapabilityRoute::method($contract));
    }

    public function testTheRouteEncodesCapabilitySegmentsAndVersion(): void
    {
        self::assertSame(
            '/capabilities/reports/summary_with-dash/v12',
            CapabilityRoute::path(CapabilityKey::fromString('reports.summary_with-dash@v12')),
        );
    }

    private function contract(
        string $key,
        SideEffectClass $effect,
        IdempotencyRule $idempotency,
    ): CapabilityContract {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference('test.handler'),
            new SchemaReference('input.json'),
            new SchemaReference('output.json'),
            new PolicyRequirement('public'),
            $effect,
            TransactionMode::NONE,
            $idempotency,
            new ExposureFlags(true, new AbilityExposure(false, false), false),
        );
    }
}
