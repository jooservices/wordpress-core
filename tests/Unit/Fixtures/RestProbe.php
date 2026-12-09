<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Fixtures {
    final class RestProbe
    {
    /** @var list<array{string, callable, int, int}> */
    public static array $actions = [];

    /** @var array<string, array<string, array<string, mixed>>> */
    public static array $routes = [];

    /** @var list<mixed> */
    public static array $inputs = [];

    /** @var list<?string> the If-Match values the dispatcher was given, newest last */
    public static array $ifMatches = [];

    /** @var list<?string> the Idempotency-Key values the dispatcher was given, newest last */
    public static array $idempotencyKeys = [];

    public static string $currentAction = '';

    public static string $requestId = 'd34fda7e-f098-4ce0-b71e-50335c9a6a2a';

    /** @var list<string> the request ids the audit stage was given, newest last */
    public static array $auditedRequestIds = [];

    public static bool $routeRegistrationSucceeds = true;

    public static ?\Throwable $restUrlFailure = null;

    public static function reset(): void
    {
        self::$actions = [];
        self::$routes = [];
        self::$inputs = [];
        self::$ifMatches = [];
        self::$idempotencyKeys = [];
        self::$currentAction = '';
        self::$requestId = 'd34fda7e-f098-4ce0-b71e-50335c9a6a2a';
        self::$auditedRequestIds = [];
        self::$routeRegistrationSucceeds = true;
        self::$restUrlFailure = null;
    }
    }
}

namespace {
    use JOOservices\Core\Tests\Unit\Fixtures\RestProbe;

    final class WP_REST_Request
    {
        /**
         * @param array<string, mixed>|null $query
         * @param array<string, mixed>|null $json
         * @param array<string, string> $headers
         */
        public function __construct(
            private readonly string $method,
            private readonly string $route,
            private readonly ?array $query = null,
            private readonly ?array $json = null,
            private readonly array $headers = [],
        ) {
        }

        public function get_method(): string
        {
            return $this->method;
        }

        public function get_route(): string
        {
            return $this->route;
        }

        public function get_header(string $name): ?string
        {
            return $this->headers[$name] ?? null;
        }

        /** @return array<string, mixed>|null */
        public function get_query_params(): ?array
        {
            return $this->query;
        }

        /** @return array<string, mixed>|null */
        public function get_json_params(): ?array
        {
            return $this->json;
        }
    }

    final class WP_REST_Response
    {
        /** @var array<string, string> */
        private array $headers = [];

        public function __construct(private readonly mixed $data, private readonly int $status = 200)
        {
        }

        public function get_data(): mixed
        {
            return $this->data;
        }

        public function get_status(): int
        {
            return $this->status;
        }

        /** @return array<string, string> */
        public function get_headers(): array
        {
            return $this->headers;
        }

        public function header(string $name, string $value): void
        {
            $this->headers[strtolower($name)] = $value;
        }
    }

    function add_action(string $hook, callable $callback): void
    {
        RestProbe::$actions[] = [$hook, $callback, 10, 1];
    }

    function doing_action(?string $hook = null): bool
    {
        return $hook === RestProbe::$currentAction;
    }

    /** @param array<string, mixed> $arguments */
    function register_rest_route(string $namespace, string $route, array $arguments): bool
    {
        RestProbe::$routes[$namespace][$route] = $arguments;

        return RestProbe::$routeRegistrationSucceeds;
    }

    function wp_generate_uuid4(): string
    {
        return RestProbe::$requestId;
    }

    function rest_url(string $route): string
    {
        if (RestProbe::$restUrlFailure !== null) {
            throw RestProbe::$restUrlFailure;
        }

        return 'https://site.test/wp-json' . $route;
    }

    function __return_true(): bool
    {
        return true;
    }
}
