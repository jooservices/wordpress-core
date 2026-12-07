<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Rest;

use Closure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Http\Problem\Problem;
use JOOservices\Core\Http\CapabilityRoute;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use LogicException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Registers exposed capabilities as WordPress routes and translates each request through
 * the shared dispatcher into the Core response envelope.
 */
final class RestExposureAdapter
{
    public const NAMESPACE = 'joos/v1';

    public const REGISTER_HOOK = 'rest_api_init';

    /**
     * @param Closure(): iterable<CapabilityContract> $contracts Read when the WordPress hook fires.
     */
    public function __construct(
        private readonly Closure $contracts,
        private readonly CapabilityDispatcher $dispatcher,
        private readonly ProblemRenderer $problems,
    ) {
    }

    public function listen(): void
    {
        add_action(self::REGISTER_HOOK, [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        if (function_exists('doing_action') && !doing_action(self::REGISTER_HOOK)) {
            throw new LogicException('REST routes can only be registered during the rest_api_init action.');
        }

        foreach (($this->contracts)() as $contract) {
            if (!$contract->exposure->rest) {
                continue;
            }

            $route = CapabilityRoute::path($contract->key);
            $method = CapabilityRoute::method($contract);
            $arguments = [
                'methods' => $method,
                'callback' => fn (WP_REST_Request $request): WP_REST_Response => $this->dispatch(
                    $contract,
                    $method,
                    $request,
                ),
                // Authorization belongs to the capability pipeline, never this transport.
                'permission_callback' => '__return_true',
            ];

            if (!register_rest_route(self::NAMESPACE, $route, $arguments)) {
                throw new RuntimeException(
                    sprintf('WordPress refused the REST route for capability %s.', $contract->key->toString()),
                );
            }
        }
    }

    private function dispatch(
        CapabilityContract $contract,
        string $method,
        WP_REST_Request $request,
    ): WP_REST_Response {
        // A failure before the dispatch answers still has to carry an identifier, so the
        // transport starts with one of its own and replaces it with the dispatch's as
        // soon as there is one: what the caller is told, what X-Request-ID carries and
        // what the audit trail holds are then the same value.
        $requestId = wp_generate_uuid4();

        try {
            $response = $this->dispatcher->dispatch($contract->key, $this->input($method, $request));
            $requestId = $response->requestId;

            if ($response->problemCode !== null) {
                return $this->problem(
                    new ProblemException($response->problemCode, $response->fieldErrors),
                    $request,
                    $requestId,
                );
            }

            return $this->success($response, $request, $requestId);
        } catch (Throwable $failure) {
            return $this->problem($failure, $request, $requestId);
        }
    }

    private function input(string $method, WP_REST_Request $request): mixed
    {
        if ($method === 'GET') {
            return $request->get_query_params() ?? [];
        }

        return $request->get_json_params() ?? [];
    }

    private function success(
        PipelineResponse $response,
        WP_REST_Request $request,
        string $requestId,
    ): WP_REST_Response {
        $document = [
            'data' => $response->body,
            'meta' => ['request_id' => $requestId],
        ];

        if (is_array($response->body) && array_is_list($response->body)) {
            $document['links'] = ['self' => rest_url($request->get_route())];
        }

        $restResponse = new WP_REST_Response($document);
        $restResponse->header('X-Request-ID', $requestId);

        return $restResponse;
    }

    private function problem(
        Throwable $failure,
        WP_REST_Request $request,
        string $requestId,
    ): WP_REST_Response {
        $problem = $this->problems->render($failure, $request->get_route());
        $document = $problem->toArray();
        $document['meta'] = ['request_id' => $requestId];
        $restResponse = new WP_REST_Response($document, $problem->status());
        $restResponse->header('Content-Type', Problem::MEDIA_TYPE);
        $restResponse->header('X-Request-ID', $requestId);

        return $restResponse;
    }
}
