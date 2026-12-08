<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Settings;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Settings\ExposedSettings;
use JOOservices\Core\Settings\SettingsCapabilities;
use JOOservices\Core\Settings\SettingsListHandler;
use JOOservices\Core\Settings\SettingsReader;
use JOOservices\Core\Tests\Unit\Capability\Pagination\TestSigner;
use PHPUnit\Framework\TestCase;

/**
 * settings.list@v1 answers one page of the allowlist and no key outside it.
 */
final class SettingsListHandlerTest extends TestCase
{
    public function testItReturnsOnlyAllowlistedKeysAndRedactsThemAsAReadWould(): void
    {
        $handler = $this->handler(
            ['zeta', 'alpha', 'api_key'],
            ['alpha' => 'Ada', 'api_key' => 'plain', 'zeta' => false, 'hidden_token' => 'secret-value'],
        );

        $answer = $handler->handle(['after' => null, 'limit' => 10]);

        self::assertSame([
            'items' => [
                ['key' => 'alpha', 'value' => 'Ada'],
                ['key' => 'api_key', 'value' => Redactor::PLACEHOLDER],
                ['key' => 'zeta', 'value' => false],
            ],
            'next' => null,
        ], $answer);
    }

    public function testACredentialValueIsRedactedWhateverItsKeyIsCalled(): void
    {
        $secret = 'Bearer joowp125.secret.value';
        $handler = $this->handler(['blogdescription'], ['blogdescription' => $secret]);

        $answer = $handler->handle(['after' => null, 'limit' => 10]);

        self::assertIsArray($answer);
        $items = $answer['items'];
        self::assertIsArray($items);
        $first = $items[0] ?? null;
        self::assertIsArray($first);
        self::assertSame(Redactor::PLACEHOLDER, $first['value'] ?? null);
        self::assertStringNotContainsString($secret, (string) json_encode($answer));
    }

    public function testAnAllowlistedKeyTheSiteDoesNotStoreAnswersNull(): void
    {
        $handler = $this->handler(['blogname'], []);

        self::assertSame(
            ['items' => [['key' => 'blogname', 'value' => null]], 'next' => null],
            $handler->handle(['after' => null, 'limit' => 10]),
        );
    }

    public function testThePageStopsAfterTheLastKeyItHoldsAndTheNextPageStartsThere(): void
    {
        $handler = $this->handler(['a', 'b', 'c', 'd'], ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D']);

        $first = $handler->handle(['after' => null, 'limit' => 2]);
        self::assertSame([
            'items' => [['key' => 'a', 'value' => 'A'], ['key' => 'b', 'value' => 'B']],
            'next' => 'b',
        ], $first);

        $second = $handler->handle(['after' => 'b', 'limit' => 2]);
        self::assertSame([
            'items' => [['key' => 'c', 'value' => 'C'], ['key' => 'd', 'value' => 'D']],
            'next' => null,
        ], $second);
    }

    public function testAPositionPastTheLastKeyAnswersAnEmptyPage(): void
    {
        $handler = $this->handler(['alpha'], ['alpha' => 'Ada']);

        self::assertSame(
            ['items' => [], 'next' => null],
            $handler->handle(['after' => 'alpha', 'limit' => 2]),
        );
    }

    public function testItWalksEveryPageOfAResultLargerThanOnePage(): void
    {
        // Five allowlisted keys and a page of two, so the walk has to come back. The
        // cursor is the paging layer's, and the handler is only ever given a key.
        $stored = [
            'alpha' => 'Ada',
            'api_key' => 'plain',
            'beta' => false,
            'middle' => 'Bearer secret.value',
            'hidden_token' => 'must-not-appear',
        ];
        $handler = $this->handler(['zeta', 'alpha', 'api_key', 'middle', 'beta'], $stored);
        $stage = new class ($handler) implements ExecutionStage {
            /** @var list<array<mixed>> */
            public array $seen = [];

            public function __construct(private readonly SettingsListHandler $handler)
            {
            }

            public function process(PipelineContext $context): PipelineResponse
            {
                $input = $context->input;
                $this->seen[] = is_array($input) ? $input : [];

                return PipelineResponse::success($this->handler->handle($input));
            }
        };
        $execution = new PagedExecution($stage, new TestSigner());
        $contract = null;

        foreach (SettingsCapabilities::contracts() as $candidate) {
            if ($candidate->key->toString() === 'settings.list@v1') {
                $contract = $candidate;
            }
        }

        self::assertNotNull($contract);
        $seen = [];
        $cursor = null;
        $pages = 0;

        do {
            $input = ['pageSize' => 2];

            if (is_string($cursor)) {
                $input['cursor'] = $cursor;
            }

            $response = $execution->process(new PipelineContext($contract, $input, 'request-1'));
            self::assertNull($response->problemCode);
            $body = $response->body;
            self::assertIsArray($body);
            $items = $body['items'];
            self::assertIsArray($items);
            self::assertNotSame([], $items);
            self::assertLessThanOrEqual(2, count($items));

            foreach ($items as $item) {
                self::assertIsArray($item);
                $seen[] = $item;
            }

            $cursor = $body['next'];
            self::assertTrue($cursor === null || is_string($cursor));
            ++$pages;
        } while (is_string($cursor) && $pages < 10);

        // Three pages is the whole list: the loop only stops early when next is null,
        // so a cursor that never ended would be counted as the safety cap instead.
        self::assertSame(3, $pages);
        self::assertSame(['alpha', 'api_key', 'beta', 'middle', 'zeta'], array_column($seen, 'key'));
        self::assertSame(
            ['Ada', Redactor::PLACEHOLDER, false, Redactor::PLACEHOLDER, null],
            array_column($seen, 'value'),
        );
        self::assertStringNotContainsString('Bearer secret.value', (string) json_encode($seen));
        self::assertStringNotContainsString('must-not-appear', (string) json_encode($seen));
        self::assertSame(['pageSize' => 2, 'after' => null, 'limit' => 2], $stage->seen[0]);
        self::assertArrayNotHasKey('cursor', $stage->seen[0]);
        self::assertSame('api_key', $stage->seen[1]['after'] ?? null);
        self::assertSame('middle', $stage->seen[2]['after'] ?? null);
    }

    public function testTheContractDeclaresPagingAndTheSchemaDoesNot(): void
    {
        $list = null;

        foreach (SettingsCapabilities::contracts() as $contract) {
            if ($contract->key->toString() === 'settings.list@v1') {
                $list = $contract;
            }
        }

        self::assertNotNull($list);
        self::assertNotNull($list->pagination);
        self::assertSame(20, $list->pagination->defaultSize);
        self::assertSame(100, $list->pagination->maximumSize);
        self::assertSame(SettingsListHandler::class, $list->handler->serviceId);

        $schema = (string) file_get_contents(dirname(__DIR__, 3) . '/schemas/settings/list-input.json');
        self::assertStringNotContainsString('pageSize', $schema);
        self::assertStringNotContainsString('cursor', $schema);
    }

    public function testAnInputThePagingLayerWouldNotGiveIsAnInternalFault(): void
    {
        $handler = $this->handler(['blogname'], []);

        foreach (
            [
                'blogname',
                [],
                ['limit' => 2],
                ['after' => null],
                ['after' => 1, 'limit' => 2],
                ['after' => null, 'limit' => '2'],
                ['after' => 'blogname', 'limit' => 0],
                ['after' => null, 'limit' => -1],
            ] as $input
        ) {
            try {
                $handler->handle($input);
                self::fail('The handler accepted an input the paging layer would not give it.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }

    /**
     * @param list<string> $exposed
     * @param array<string, mixed> $stored
     */
    private function handler(array $exposed, array $stored): SettingsListHandler
    {
        $reader = new class ($stored) implements SettingsReader {
            /** @param array<string, mixed> $stored */
            public function __construct(private readonly array $stored)
            {
            }

            public function read(string $key): mixed
            {
                return array_key_exists($key, $this->stored) ? $this->stored[$key] : null;
            }
        };

        return new SettingsListHandler(new ExposedSettings($exposed), $reader, new Redactor());
    }
}
