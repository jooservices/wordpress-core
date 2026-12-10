<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Registry;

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
use JOOservices\Core\Capability\Etag\ConditionalWrite;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Capability\Pagination\Pagination;
use JOOservices\Core\Capability\RateLimit\RateLimit;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Registry\CapabilityListHandler;
use JOOservices\Core\Registry\ContractDescription;
use JOOservices\Core\Registry\RegistryCapabilities;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\Fixtures\StaticCapabilityHandler;
use PHPUnit\Framework\TestCase;

/**
 * capability.list@v1 answers the registry of this installation: what exists, what each
 * operation needs, and the two schema documents a caller is judged by.
 */
final class CapabilityListHandlerTest extends TestCase
{
    private const BASE_URI = 'https://schemas.jooservices.com/core/';

    public function testAC1ItAnswersEachCapabilityWithItsKeyVersionExposurePolicyAndFlags(): void
    {
        $handler = $this->handler([
            $this->contract('settings.get@v1'),
        ]);

        $answer = $handler->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $entry = $items[0] ?? null;
        self::assertIsArray($entry);
        self::assertSame('settings.get@v1', $entry['key'] ?? null);
        self::assertSame(1, $entry['version'] ?? null);
        self::assertSame('manage_options', $entry['policy'] ?? null);
        self::assertSame('pure', $entry['side_effect'] ?? null);
        self::assertSame([
            'rest' => true,
            'abilities' => ['enabled' => true, 'show_in_rest' => false],
            'wp_cli' => true,
        ], $entry['exposure'] ?? null);
        self::assertFalse($entry['paginated'] ?? null);
        self::assertFalse($entry['conditional_write'] ?? null);
        self::assertFalse($entry['rate_limited'] ?? null);
    }

    public function testAC1EachCrossCuttingRuleIsReportedWhenTheContractDeclaresIt(): void
    {
        // The flags say that a rule applies, which is what a caller has to handle: a
        // page carries a cursor, a write needs If-Match, a call may be refused as too
        // frequent. The numbers behind them stay Core's to change.
        $handler = $this->handler([
            $this->contract(
                'schedule.update@v1',
                sideEffect: SideEffectClass::LOCAL_WRITE,
                pagination: new Pagination(defaultSize: 20, maximumSize: 100),
                conditionalWrite: new ConditionalWrite(),
                rateLimit: new RateLimit(calls: 30, windowSeconds: 60),
            ),
        ]);

        $answer = $handler->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $entry = $items[0] ?? null;
        self::assertIsArray($entry);
        self::assertSame('local_write', $entry['side_effect'] ?? null);
        self::assertTrue($entry['paginated'] ?? null);
        self::assertTrue($entry['conditional_write'] ?? null);
        self::assertTrue($entry['rate_limited'] ?? null);
    }

    public function testAC2TheSchemasAreTheDocumentsTheValidationStageLoads(): void
    {
        $handler = $this->handler([$this->contract('settings.get@v1')]);

        $answer = $handler->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $entry = $items[0] ?? null;
        self::assertIsArray($entry);
        self::assertEquals($this->onDisk('schemas/settings/get-input.json'), $entry['input_schema'] ?? null);
        self::assertEquals($this->onDisk('schemas/settings/get-output.json'), $entry['output_schema'] ?? null);
    }

    public function testAC2ACapabilityWhoseSchemaFileIsABooleanSchemaDoesNotFailThePage(): void
    {
        // "true" is a valid schema that load() accepts, and a registration never reads
        // the file. A listing that threw on it would fail every page that held this
        // capability and hide the others on that page with it.
        $handler = $this->handler([
            $this->contract(
                'module.open@v1',
                inputFile: 'tests/Unit/Capability/Schema/fixtures/true.json',
                outputFile: 'tests/Unit/Capability/Schema/fixtures/true.json',
            ),
            $this->contract('settings.get@v1'),
        ]);

        $answer = $handler->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertSame(['module.open@v1', 'settings.get@v1'], $this->keys($answer));
        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $boolean = $items[0] ?? null;
        self::assertIsArray($boolean);
        self::assertTrue($boolean['input_schema'] ?? null);
        self::assertTrue($boolean['output_schema'] ?? null);
    }

    public function testAC4ThePageIsOrderedByKeyWhateverOrderTheAreasRegisteredIn(): void
    {
        // The registry answers in registration order, which depends on which areas and
        // modules booted first. A cursor needs an order that holds between requests.
        $handler = $this->handler([
            $this->contract('settings.set@v1'),
            $this->contract('cache.get@v1'),
            $this->contract('settings.get@v1'),
        ]);

        $answer = $handler->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertSame(
            ['cache.get@v1', 'settings.get@v1', 'settings.set@v1'],
            $this->keys($answer),
        );
    }

    public function testAC4APageStopsAtItsLimitAndNamesWhereTheNextOneStarts(): void
    {
        $handler = $this->handler([
            $this->contract('settings.get@v1'),
            $this->contract('settings.set@v1'),
            $this->contract('cache.get@v1'),
        ]);

        $first = $handler->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 2]);
        self::assertSame(['cache.get@v1', 'settings.get@v1'], $this->keys($first));
        self::assertIsArray($first);
        self::assertSame('settings.get@v1', $first[PagedExecution::NEXT] ?? null);

        $second = $handler->handle([
            PagedExecution::AFTER => 'settings.get@v1',
            PagedExecution::LIMIT => 2,
        ]);
        self::assertSame(['settings.set@v1'], $this->keys($second));
        self::assertIsArray($second);
        // The last page says so with null rather than with the key it stopped at.
        self::assertNull($second[PagedExecution::NEXT]);
    }

    public function testAnInstallationThatRegisteredNothingAnswersAnEmptyPage(): void
    {
        $answer = $this->handler([])->handle([PagedExecution::AFTER => null, PagedExecution::LIMIT => 10]);

        self::assertSame([PagedExecution::ITEMS => [], PagedExecution::NEXT => null], $answer);
    }

    public function testAC3TheContractIsAPrivilegedReadExposedEverywhere(): void
    {
        $contracts = RegistryCapabilities::contracts();
        self::assertCount(1, $contracts);
        $list = $contracts[0];

        self::assertSame('capability.list@v1', $list->key->toString());
        self::assertSame(CapabilityListHandler::class, $list->handler->serviceId);
        self::assertSame('manage_options', $list->requiredPolicy->name);
        self::assertSame(SideEffectClass::PURE, $list->sideEffectClass);
        self::assertSame(TransactionMode::NONE, $list->transactionMode);
        self::assertSame(IdempotencyRule::IDEMPOTENT, $list->idempotencyRule);
        self::assertTrue($list->exposure->rest);
        self::assertTrue($list->exposure->abilities->enabled);
        self::assertTrue($list->exposure->abilities->showInRest);
        self::assertTrue($list->exposure->wpCli);
        self::assertNotNull($list->pagination);
        self::assertSame('schemas/capability/list-input.json', $list->inputSchema->fileName);
        self::assertSame('schemas/capability/list-output.json', $list->outputSchema->fileName);
    }

    /**
     * @return array<string, array{array<mixed>}>
     */
    public static function inputsThePagingLayerWouldNotGive(): array
    {
        return [
            'no members at all' => [[]],
            'no position' => [[PagedExecution::LIMIT => 10]],
            'a position that is not text' => [[PagedExecution::AFTER => 7, PagedExecution::LIMIT => 10]],
            'no limit' => [[PagedExecution::AFTER => null]],
            'a limit that is not a number' => [[PagedExecution::AFTER => null, PagedExecution::LIMIT => '10']],
            'a limit below one' => [[PagedExecution::AFTER => null, PagedExecution::LIMIT => 0]],
        ];
    }

    /**
     * @param array<mixed> $input
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('inputsThePagingLayerWouldNotGive')]
    public function testADispatchWithoutThePagingLayerIsRefused(array $input): void
    {
        // Guessing a page would skip or repeat entries without saying so, so the only
        // honest answer is that this ran in a way it cannot run.
        $handler = $this->handler([$this->contract('settings.get@v1')]);

        $this->expectException(ProblemException::class);

        try {
            $handler->handle($input);
        } catch (ProblemException $refusal) {
            self::assertSame('joos.internal', $refusal->problemCode());
            throw $refusal;
        }
    }

    public function testAnInputThatIsNotNamedMembersAtAllIsRefused(): void
    {
        $handler = $this->handler([$this->contract('settings.get@v1')]);

        $this->expectException(ProblemException::class);
        $handler->handle('not an object');
    }

    /**
     * @param list<CapabilityContract> $contracts
     */
    private function handler(array $contracts): CapabilityListHandler
    {
        $registry = new CapabilityRegistry();
        $container = new RuntimeContainer([
            new ServiceDefinition(StaticCapabilityHandler::class, StaticCapabilityHandler::class, [[]]),
        ]);

        foreach ($contracts as $contract) {
            $registry->register($contract, $container);
        }

        return new CapabilityListHandler(
            $registry,
            new ContractDescription(new SchemaLoader(self::BASE_URI, $this->schemaDirectory())),
        );
    }

    private function contract(
        string $key,
        SideEffectClass $sideEffect = SideEffectClass::PURE,
        ?Pagination $pagination = null,
        ?ConditionalWrite $conditionalWrite = null,
        ?RateLimit $rateLimit = null,
        string $inputFile = 'schemas/settings/get-input.json',
        string $outputFile = 'schemas/settings/get-output.json',
    ): CapabilityContract {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference(StaticCapabilityHandler::class),
            new SchemaReference($inputFile),
            new SchemaReference($outputFile),
            new PolicyRequirement('manage_options'),
            $sideEffect,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(true, false), true),
            pagination: $pagination,
            conditionalWrite: $conditionalWrite,
            rateLimit: $rateLimit,
        );
    }

    /**
     * The keys of one answer, in the order it answered them.
     *
     * @return list<string>
     */
    private function keys(mixed $answer): array
    {
        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $keys = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            $key = $item['key'] ?? null;
            self::assertIsString($key);
            $keys[] = $key;
        }

        return $keys;
    }

    private function onDisk(string $fileName): mixed
    {
        $path = $this->schemaDirectory() . '/' . $fileName;
        $contents = file_get_contents($path);
        self::assertIsString($contents);

        return json_decode($contents, false);
    }

    private function schemaDirectory(): string
    {
        return dirname(__DIR__, 3);
    }
}
