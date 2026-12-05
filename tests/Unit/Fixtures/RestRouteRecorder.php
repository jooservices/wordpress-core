<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Fixtures {
    /**
     * Records the routes handed to WordPress without also defining the action functions, for the
     * tests that exercise the adapter on a WordPress that has none of them yet.
     */
    final class RestRouteRecorder
    {
        /** @var list<string> */
        public static array $routes = [];

        public static bool $accepts = true;
    }
}

namespace {
    use JOOservices\Core\Tests\Unit\Fixtures\RestRouteRecorder;

    /** @param array<string, mixed> $arguments */
    function register_rest_route(string $namespace, string $route, array $arguments): bool
    {
        RestRouteRecorder::$routes[] = $namespace . $route;

        return RestRouteRecorder::$accepts;
    }
}
