<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Settings;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Etag\ConditionalExecution;
use JOOservices\Core\Capability\Etag\ConditionalStateReaders;
use JOOservices\Core\Capability\Etag\ConditionalWrite;
use JOOservices\Core\Capability\Etag\Etag;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Settings\ExposedSettings;
use JOOservices\Core\Settings\SettingsConditionalStateReader;
use JOOservices\Core\Settings\SettingsReader;
use JOOservices\Core\Settings\SettingsSetHandler;
use PHPUnit\Framework\TestCase;

/**
 * The settings read, edit, write-back story run through the conditional concern: a stale
 * If-Match must leave the stored value exactly as it was, which a recording writer proves.
 */
final class SettingsConditionalWriteTest extends TestCase
{
    public function testAStaleIfMatchRefusesAndStoresNothing(): void
    {
        $writer = new RecordingSettingsWriter();
        $conditional = $this->conditional($writer, 'Ada');

        $stale = Etag::fromState(['key' => 'blogname', 'value' => 'Old']);
        $response = $conditional->process(new PipelineContext(
            $this->contract(),
            ['key' => 'blogname', 'value' => 'New'],
            'request-1',
            $stale,
        ));

        self::assertSame('joos.conflict', $response->problemCode);
        self::assertSame([], $writer->writes, 'A refused write must not reach the writer.');
    }

    public function testAMatchingIfMatchWritesTheNewValue(): void
    {
        $writer = new RecordingSettingsWriter();
        $conditional = $this->conditional($writer, 'Ada');

        $current = Etag::fromState(['key' => 'blogname', 'value' => 'Ada']);
        $response = $conditional->process(new PipelineContext(
            $this->contract(),
            ['key' => 'blogname', 'value' => 'New'],
            'request-1',
            $current,
        ));

        self::assertNull($response->problemCode);
        self::assertSame([['blogname', 'New']], $writer->writes);
    }

    private function conditional(RecordingSettingsWriter $writer, string $stored): ConditionalExecution
    {
        $handler = new SettingsSetHandler(new ExposedSettings(['blogname']), $writer, new Redactor());
        $reader = new SettingsConditionalStateReader($this->reader($stored), new Redactor());
        $execution = new class ($handler) implements ExecutionStage {
            public function __construct(private readonly CapabilityHandler $handler)
            {
            }

            public function process(PipelineContext $context): PipelineResponse
            {
                return PipelineResponse::success($this->handler->handle($context->input));
            }
        };

        return new ConditionalExecution(
            $execution,
            new ConditionalStateReaders(['settings.set@v1' => $reader]),
        );
    }

    private function reader(string $value): SettingsReader
    {
        return new class ($value) implements SettingsReader {
            public function __construct(private readonly string $value)
            {
            }

            public function read(string $key): mixed
            {
                return $this->value;
            }
        };
    }

    private function contract(): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString('settings.set@v1'),
            new CapabilityHandlerReference('settings.set'),
            new SchemaReference('input.json'),
            new SchemaReference('output.json'),
            new PolicyRequirement('manage_options'),
            SideEffectClass::LOCAL_WRITE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(false, false), true),
            conditionalWrite: new ConditionalWrite(),
        );
    }
}
