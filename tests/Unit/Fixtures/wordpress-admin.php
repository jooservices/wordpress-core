<?php

declare(strict_types=1);

/**
 * Stand-ins for the WordPress admin functions the admin application page calls, recording
 * what they were asked. What WordPress does with a menu page and a script is proved in
 * the Integration suite, on a real site.
 */

namespace JOOservices\Core\Tests\Unit\Fixtures {
    final class AdminProbe
    {
        /** @var list<array{0: string, 1: callable, 2: int, 3: int}> */
        public static array $actions = [];

        /** @var list<array{title: string, menu: string, capability: string, slug: string, callback: callable, icon: string, position: int|float|null}> */
        public static array $menuPages = [];

        /** @var list<array{handle: string, src: string, deps: list<string>, version: string|bool|null, args: mixed}> */
        public static array $scripts = [];

        /** @var list<array{handle: string, data: string, position: string}> */
        public static array $inlineScripts = [];

        /** @var list<string> */
        public static array $styles = [];

        /** @var list<string> What the nonce was asked for. */
        public static array $nonceActions = [];

        public static string $hookSuffix = 'toplevel_page_joos-core';

        public static string $restUrl = 'https://example.test/wp-json/';
    }
}

namespace {
    use JOOservices\Core\Tests\Unit\Fixtures\AdminProbe;

    function add_action(string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1): bool
    {
        AdminProbe::$actions[] = [$hook_name, $callback, $priority, $accepted_args];

        return true;
    }

    function add_menu_page(
        string $page_title,
        string $menu_title,
        string $capability,
        string $menu_slug,
        callable $callback,
        string $icon_url = '',
        int|float|null $position = null,
    ): string {
        AdminProbe::$menuPages[] = [
            'title' => $page_title,
            'menu' => $menu_title,
            'capability' => $capability,
            'slug' => $menu_slug,
            'callback' => $callback,
            'icon' => $icon_url,
            'position' => $position,
        ];

        return AdminProbe::$hookSuffix;
    }

    /**
     * @param list<string> $deps
     */
    function wp_enqueue_script(
        string $handle,
        string $src = '',
        array $deps = [],
        string|bool|null $ver = false,
        mixed $args = [],
    ): void {
        AdminProbe::$scripts[] = [
            'handle' => $handle,
            'src' => $src,
            'deps' => $deps,
            'version' => $ver,
            'args' => $args,
        ];
    }

    function wp_add_inline_script(string $handle, string $data, string $position = 'after'): bool
    {
        AdminProbe::$inlineScripts[] = ['handle' => $handle, 'data' => $data, 'position' => $position];

        return true;
    }

    function wp_enqueue_style(string $handle): void
    {
        AdminProbe::$styles[] = $handle;
    }

    function wp_create_nonce(string $action): string
    {
        AdminProbe::$nonceActions[] = $action;

        return 'nonce-of-the-session';
    }

    function rest_url(string $path = ''): string
    {
        return AdminProbe::$restUrl . ltrim($path, '/');
    }

    function plugins_url(string $path = '', string $plugin = ''): string
    {
        return 'https://example.test/wp-content/plugins/jooservices-core/' . ltrim($path, '/');
    }
}
