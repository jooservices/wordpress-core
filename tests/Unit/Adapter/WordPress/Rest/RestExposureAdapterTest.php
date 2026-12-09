<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Rest;

use Closure;
use JOOservices\Core\Http\CapabilityRoute;
use JOOservices\Core\Adapter\WordPress\Rest\RestExposureAdapter;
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
use JOOservices\Core\Capability\Pipeline\AuditStage;
use JOOservices\Core\Capability\Pipeline\AuthenticationStage;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\PolicyStage;
use JOOservices\Core\Capability\Pipeline\ValidationStage;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Container\NotFoundException;
use JOOservices\Core\Http\Problem\Problem;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use JOOservices\Core\Tests\Unit\Fixtures\RestProbe;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RestExposureAdapterTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/RestProbe.php';
        RestProbe::reset();
    }

    public function testListeningDefersRouteRegistrationToTheRestHook(): void
    {
        $this->adapter([])->listen();

        self::assertSame(['rest_api_init'], array_column(RestProbe::$actions, 0));
        self::assertSame([], RestProbe::$routes);

        RestProbe::$currentAction = RestExposureAdapter::REGISTER_HOOK;
        RestProbe::$actions[0][1]();

        self::assertSame([], RestProbe::$routes, 'An empty registry has no routes to register.');
    }

    public function testNewlyAddedContractsAreWalkedAndUnexposedContractsAreSkipped(): void
    {
        $contracts = [$this->contract('reports.summary@v1')];
        $adapter = new RestExposureAdapter(
            static function () use (&$contracts): array {
                return $contracts;
            },
            $this->dispatcher($contracts, ['message' => 'ok'], null, null),
            new ProblemRenderer(),
        );
        $contracts[] = $this->contract('reports.latest@v2');
        $contracts[] = $this->contract('reports.internal@v1', exposed: false);
        RestProbe::$currentAction = RestExposureAdapter::REGISTER_HOOK;

        $adapter->registerRoutes();

        self::assertSame(
            ['/capabilities/reports/summary/v1', '/capabilities/reports/latest/v2'],
            array_keys(RestProbe::$routes[RestExposureAdapter::NAMESPACE]),
        );
    }

    public function testRegistrationOutsideTheRestHookIsRefused(): void
    {
        try {
            $this->adapter([])->registerRoutes();
            self::fail('Routes outside rest_api_init must be refused.');
        } catch (\LogicException $failure) {
            self::assertStringContainsString(RestExposureAdapter::REGISTER_HOOK, $failure->getMessage());
        }
    }

    public function testAWordPressRouteRegistrationFailureIsReported(): void
    {
        RestProbe::$currentAction = RestExposureAdapter::REGISTER_HOOK;
        RestProbe::$routeRegistrationSucceeds = false;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('reports.summary@v1');

        $this->adapter([$this->contract('reports.summary@v1')])->registerRoutes();
    }

    public function testListResponsesCarryDataRequestIdAndACollectionLink(): void
    {
        $contract = $this->contract('reports.summary@v1');
        $adapter = $this->adapter([$contract], [['id' => 1], ['id' => 2]]);
        $request = new \WP_REST_Request(
            'GET',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
            ['scope' => 'public'],
        );
        $response = $this->restCallback($adapter, $contract)($request);
        $data = $response->get_data();
        self::assertIsArray($data);

        self::assertSame(200, $response->get_status());
        self::assertSame(
            [
                'data' => [['id' => 1], ['id' => 2]],
                'meta' => ['request_id' => self::audited()],
                'links' => ['self' => 'https://site.test/wp-json' . $request->get_route()],
            ],
            $data,
        );
        // The caller is told the identifier the audit trail holds, not one the
        // transport made up for itself.
        self::assertSame(self::audited(), $response->get_headers()['x-request-id']);
        self::assertNotSame(RestProbe::$requestId, self::audited());
        self::assertSame(
            ['scope' => 'public'],
            RestProbe::$inputs[0],
            'GET input comes from the query parameters.',
        );
    }

    public function testWriteResponsesUseJsonInputAndDoNotAddCollectionLinksToObjects(): void
    {
        $contract = $this->contract('settings.update@v1', SideEffectClass::LOCAL_WRITE);
        $adapter = $this->adapter([$contract], ['saved' => true]);
        $request = new \WP_REST_Request(
            'POST',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
            ['ignored' => true],
            ['value' => 'updated'],
        );
        $response = $this->restCallback($adapter, $contract)($request);
        $data = $response->get_data();
        self::assertIsArray($data);

        self::assertSame(['saved' => true], $data['data']);
        self::assertArrayNotHasKey('links', $data);
        self::assertSame(['value' => 'updated'], RestProbe::$inputs[0]);
    }

    public function testScalarResponsesDoNotAddCollectionLinks(): void
    {
        $contract = $this->contract('reports.status@v1');
        $adapter = $this->adapter([$contract], 'ready');
        $request = new \WP_REST_Request(
            'GET',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
        );
        $response = $this->restCallback($adapter, $contract)($request);
        $data = $response->get_data();
        self::assertIsArray($data);

        self::assertSame('ready', $data['data']);
        self::assertArrayNotHasKey('links', $data);
    }

    public function testAResponseCarryingAnEtagSetsTheEtagHeader(): void
    {
        $contract = $this->contract('reports.summary@v1');
        $etag = '"etag-value"';
        $adapter = $this->adapter([$contract], ['message' => 'ok'], etag: $etag);
        $request = new \WP_REST_Request(
            'GET',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
        );

        $response = $this->restCallback($adapter, $contract)($request);

        self::assertSame($etag, $response->get_headers()['etag']);
    }

    public function testAConditionalReadWithAMatchingIfNoneMatchAnswers304WithoutABody(): void
    {
        $contract = $this->contract('reports.summary@v1');
        $etag = '"etag-value"';
        $adapter = $this->adapter([$contract], ['message' => 'ok'], etag: $etag);
        $request = new \WP_REST_Request(
            'GET',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
            headers: ['If-None-Match' => $etag],
        );

        $response = $this->restCallback($adapter, $contract)($request);

        self::assertSame(304, $response->get_status());
        self::assertNull($response->get_data());
        self::assertSame($etag, $response->get_headers()['etag']);
    }

    public function testAConditionalReadWithADifferentIfNoneMatchAnswersTheBody(): void
    {
        $contract = $this->contract('reports.summary@v1');
        $adapter = $this->adapter([$contract], ['message' => 'ok'], etag: '"etag-value"');
        $request = new \WP_REST_Request(
            'GET',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
            headers: ['If-None-Match' => '"stale"'],
        );

        $response = $this->restCallback($adapter, $contract)($request);

        self::assertSame(200, $response->get_status());
        $data = $response->get_data();
        self::assertIsArray($data);
        self::assertSame(['message' => 'ok'], $data['data']);
    }

    public function testTheIfMatchHeaderIsHandedToTheDispatcher(): void
    {
        $contract = $this->contract('settings.update@v1', SideEffectClass::LOCAL_WRITE);
        $adapter = $this->adapter([$contract], ['saved' => true]);
        $request = new \WP_REST_Request(
            'POST',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
            [],
            ['value' => 'updated'],
            ['If-Match' => '"etag-value"'],
        );

        $this->restCallback($adapter, $contract)($request);

        self::assertSame(['"etag-value"'], RestProbe::$ifMatches);
    }

    public function testARefusalThatKnowsWhenToRetrySaysSoInTheDocument(): void
    {
        // A refusal with no hint leaves a client guessing, and a client that guesses
        // either waits too long or keeps hammering the site it was refused by.
        $contract = $this->contract('reports.summary@v1');
        $refusal = PipelineResponse::refusal('joos.rate_limited')->retryAfter(37);
        $adapter = $this->adapter([$contract], null, validationResponse: $refusal);
        $request = new \WP_REST_Request(
            'GET',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
            [],
        );

        $response = $this->restCallback($adapter, $contract)($request);
        $document = $response->get_data();

        self::assertSame(429, $response->get_status());
        self::assertIsArray($document);
        self::assertSame(37, $document['retry_after'] ?? null);
    }

    public function testARefusalThatSaysNothingAboutWaitingCarriesNoSuchMember(): void
    {
        $contract = $this->contract('reports.summary@v1');
        $adapter = $this->adapter(
            [$contract],
            null,
            validationResponse: PipelineResponse::refusal('joos.validation_failed'),
        );
        $request = new \WP_REST_Request(
            'GET',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
            [],
        );

        $document = $this->restCallback($adapter, $contract)($request)->get_data();

        self::assertIsArray($document);
        self::assertArrayNotHasKey('retry_after', $document);
    }

    public function testTheIdempotencyKeyHeaderIsHandedToTheDispatcher(): void
    {
        // The header is what makes a retry recognisable, so a transport that read it and
        // dropped it would answer every retry by running the write again.
        $contract = $this->contract('settings.update@v1', SideEffectClass::LOCAL_WRITE);
        $adapter = $this->adapter([$contract], ['saved' => true]);
        $request = new \WP_REST_Request(
            'POST',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
            [],
            ['value' => 'updated'],
            ['Idempotency-Key' => 'retry-7f3a'],
        );

        $this->restCallback($adapter, $contract)($request);

        self::assertSame(['retry-7f3a'], RestProbe::$idempotencyKeys);
    }

    public function testAWriteWithNoIdempotencyKeyHandsTheDispatcherNone(): void
    {
        $contract = $this->contract('settings.update@v1', SideEffectClass::LOCAL_WRITE);
        $adapter = $this->adapter([$contract], ['saved' => true]);
        $request = new \WP_REST_Request(
            'POST',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
            [],
            ['value' => 'updated'],
        );

        $this->restCallback($adapter, $contract)($request);

        self::assertSame([null], RestProbe::$idempotencyKeys);
    }

    public function testAnEmptyJsonBodyIsPassedAsAnEmptyInputObject(): void
    {
        $contract = $this->contract('settings.update@v1', SideEffectClass::LOCAL_WRITE);
        $adapter = $this->adapter([$contract], ['saved' => true]);
        $request = new \WP_REST_Request(
            'POST',
            RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key),
            [],
        );
        $this->restCallback($adapter, $contract)($request);

        self::assertSame([], RestProbe::$inputs[0]);
    }

    public function testPipelineRefusalsUseCatalogueProblemsAndKeepRequestMetadata(): void
    {
        $contract = $this->contract('reports.summary@v1');
        $refusal = PipelineResponse::refusal(
            'joos.validation_failed',
            [new \JOOservices\Core\Error\FieldError('/name', 'type', 'Must be a string.')],
        );
        $adapter = $this->adapter([$contract], validationResponse: $refusal);
        $path = RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key);
        $response = $this->restCallback($adapter, $contract)(new \WP_REST_Request('GET', $path));
        $body = $response->get_data();
        self::assertIsArray($body);

        self::assertSame(422, $response->get_status());
        self::assertSame(Problem::MEDIA_TYPE, $response->get_headers()['content-type']);
        self::assertSame('joos.validation_failed', $body['code']);
        self::assertSame($path, $body['instance']);
        $meta = $body['meta'] ?? null;
        self::assertIsArray($meta);
        self::assertSame(self::audited(), $meta['request_id'] ?? null);
        $errors = $body['errors'] ?? null;
        self::assertIsArray($errors);
        $firstError = $errors[0] ?? null;
        self::assertIsArray($firstError);
        self::assertSame('/name', $firstError['path'] ?? null);
    }

    public function testThrownFailuresBecomeInternalProblemsWithoutLeakingTheirMessages(): void
    {
        $contract = $this->contract('reports.summary@v1');
        $adapter = $this->adapter(
            [$contract],
            executionFailure: new RuntimeException('private implementation detail'),
        );
        $path = RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key);
        $response = $this->restCallback($adapter, $contract)(new \WP_REST_Request('GET', $path));
        $body = $response->get_data();
        self::assertIsArray($body);

        self::assertSame(500, $response->get_status());
        self::assertSame('application/problem+json', $response->get_headers()['content-type']);
        self::assertSame('joos.internal', $body['code']);
        self::assertSame($path, $body['instance']);
        self::assertStringNotContainsString('private implementation detail', json_encode($body, JSON_THROW_ON_ERROR));
    }

    public function testAFailureWhileBuildingTheResponseBecomesAnInternalProblemWithoutLeakingItsMessage(): void
    {
        $contract = $this->contract('reports.summary@v1');
        $adapter = $this->adapter([$contract], [['id' => 1]]);
        $path = RestExposureAdapter::NAMESPACE . CapabilityRoute::path($contract->key);
        $callback = $this->restCallback($adapter, $contract);
        RestProbe::$restUrlFailure = new RuntimeException('private link detail');

        $response = $callback(new \WP_REST_Request('GET', $path));
        $body = $response->get_data();
        self::assertIsArray($body);

        self::assertSame(500, $response->get_status());
        self::assertSame('joos.internal', $body['code']);
        self::assertSame($path, $body['instance']);
        // The caller is told the identifier the audit trail holds, not one the
        // transport made up for itself.
        self::assertSame(self::audited(), $response->get_headers()['x-request-id']);
        self::assertNotSame(RestProbe::$requestId, self::audited());
        self::assertStringNotContainsString('private link detail', json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @param list<CapabilityContract> $contracts */
    /**
     * The one identifier the audit stage saw during this test.
     */
    private static function audited(): string
    {
        self::assertCount(1, RestProbe::$auditedRequestIds);

        return RestProbe::$auditedRequestIds[0];
    }

    /**
     * @param list<CapabilityContract> $contracts
     */
    private function adapter(
        array $contracts,
        mixed $output = ['message' => 'ok'],
        ?PipelineResponse $validationResponse = null,
        ?RuntimeException $executionFailure = null,
        ?string $etag = null,
    ): RestExposureAdapter {
        return new RestExposureAdapter(
            static fn (): array => $contracts,
            $this->dispatcher($contracts, $output, $validationResponse, $executionFailure, $etag),
            new ProblemRenderer(),
        );
    }

    /** @param list<CapabilityContract> $contracts */
    private function dispatcher(
        array $contracts,
        mixed $output,
        ?PipelineResponse $validationResponse,
        ?RuntimeException $executionFailure,
        ?string $etag = null,
    ): CapabilityDispatcher {
        $registry = new CapabilityRegistry();
        $handlers = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                if (!$this->has($id)) {
                    throw NotFoundException::for($id);
                }

                return new class implements CapabilityHandler {
                    public function handle(mixed $input): mixed
                    {
                        return $input;
                    }
                };
            }

            public function has(string $id): bool
            {
                return $id === 'test.handler';
            }
        };

        foreach ($contracts as $contract) {
            $registry->register($contract, $handlers);
        }

        $authentication = new class implements AuthenticationStage {
            public function process(PipelineContext $context): ?PipelineResponse
            {
                return null;
            }
        };
        $validation = new class ($validationResponse) implements ValidationStage {
            public function __construct(private readonly ?PipelineResponse $response)
            {
            }

            public function process(PipelineContext $context): ?PipelineResponse
            {
                RestProbe::$inputs[] = $context->input;
                RestProbe::$ifMatches[] = $context->ifMatch;
                RestProbe::$idempotencyKeys[] = $context->idempotencyKey;

                return $this->response;
            }
        };
        $policy = new class implements PolicyStage {
            public function process(PipelineContext $context): ?PipelineResponse
            {
                return null;
            }
        };
        $execution = new class ($output, $executionFailure, $etag) implements ExecutionStage {
            public function __construct(
                private readonly mixed $output,
                private readonly ?RuntimeException $failure,
                private readonly ?string $etag,
            ) {
            }

            public function process(PipelineContext $context): PipelineResponse
            {
                if ($this->failure !== null) {
                    throw $this->failure;
                }

                $response = PipelineResponse::success($this->output);

                return $this->etag === null ? $response : $response->withEtag($this->etag);
            }
        };
        $audit = new class implements AuditStage {
            public function record(PipelineContext $context, PipelineResponse $response, int $microseconds): void
            {
                RestProbe::$auditedRequestIds[] = $context->requestId;
            }
        };

        return new CapabilityDispatcher($registry, $authentication, $validation, $policy, $execution, $audit);
    }

    private function contract(
        string $key,
        SideEffectClass $effect = SideEffectClass::PURE,
        bool $exposed = true,
    ): CapabilityContract {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference('test.handler'),
            new SchemaReference('input.json'),
            new SchemaReference('output.json'),
            new PolicyRequirement('public'),
            $effect,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags($exposed, new AbilityExposure(false, false), false),
        );
    }

    /** @return Closure(\WP_REST_Request): \WP_REST_Response */
    private function restCallback(RestExposureAdapter $adapter, CapabilityContract $contract): Closure
    {
        RestProbe::$currentAction = RestExposureAdapter::REGISTER_HOOK;
        $adapter->registerRoutes();
        RestProbe::$currentAction = '';

        $route = CapabilityRoute::path($contract->key);
        $callback = RestProbe::$routes[RestExposureAdapter::NAMESPACE][$route]['callback'] ?? null;

        if (!$callback instanceof Closure) {
            throw new RuntimeException('WordPress did not record a REST callback.');
        }

        return $callback;
    }
}
