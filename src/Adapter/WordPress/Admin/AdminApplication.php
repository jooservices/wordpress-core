<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Admin;

/**
 * The one page of wp-admin that carries the admin application.
 *
 * It is a shell and nothing more: a menu entry for a caller who may manage the site, an
 * element for the application to mount into, and the built bundle loaded after the
 * WordPress packages it was built against. The page carries no data, because the
 * application reads its data through the API; a page that also printed it would be a
 * second source of the same facts.
 *
 * The menu asks for manage_options, and WordPress does the rest: it hides the entry from
 * a caller without that right and refuses the page, with its own message, to one who types
 * the address. Core writes no refusal of its own, so there is none to get out of step.
 */
final class AdminApplication
{
    public const SLUG = 'joos-core';

    /** The element the application mounts into, and the handle its script is registered under. */
    public const MOUNT = 'joos-core-admin';

    private const CAPABILITY = 'manage_options';

    private const BUNDLE = 'index.js';

    private const MANIFEST = 'index.asset.php';

    private ?string $hook = null;

    /**
     * @param string $pluginFile the main file of the plugin, which WordPress builds URLs from
     * @param string $buildDirectory where the JavaScript build wrote the bundle and its manifest
     */
    public function __construct(
        private readonly string $pluginFile,
        private readonly string $buildDirectory,
    ) {
    }

    /**
     * The application of the plugin as installed: its bundle sits in the plugin's own
     * build directory, which npm run build fills.
     */
    public static function registerOnSite(): void
    {
        $root = dirname(__DIR__, 4);

        (new self($root . '/jooservices-core.php', $root . '/build/assets'))->register();
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
    }

    public function addMenu(): void
    {
        // The suffix WordPress answers is what admin_enqueue_scripts is given on this
        // page and no other, which is how the bundle stays off every other screen.
        $this->hook = add_menu_page(
            'JOOS Core',
            'JOOS Core',
            self::CAPABILITY,
            self::SLUG,
            [$this, 'render'],
            'dashicons-admin-generic',
            80,
        );
    }

    public function render(): void
    {
        if (AssetManifest::read($this->buildDirectory . '/' . self::MANIFEST) === null) {
            // An empty page would look like a broken one. Saying what is missing turns it
            // into the one command that fixes it.
            echo '<div class="wrap"><div class="notice notice-error"><p>'
                . 'The admin application has not been built. Run <code>npm run build</code> in the plugin.'
                . '</p></div></div>';

            return;
        }

        echo '<div class="wrap"><div id="' . self::MOUNT . '"></div></div>';
    }

    /**
     * Loads the bundle on this page only.
     *
     * @param string $hook the suffix of the admin page being shown
     */
    public function enqueue(string $hook): void
    {
        if ($this->hook === null || $hook !== $this->hook) {
            return;
        }

        $manifest = AssetManifest::read($this->buildDirectory . '/' . self::MANIFEST);

        if ($manifest === null) {
            return;
        }

        // The configuration goes in before the bundle, which reads it as it starts. It
        // holds where the REST API is and the nonce of this session, which WordPress asks
        // for together with the cookie, and nothing the application could read through
        // the API instead. The tag-closing characters are escaped so a value can never end
        // the script it is printed in.
        wp_enqueue_script(
            self::MOUNT,
            plugins_url('build/assets/' . self::BUNDLE, $this->pluginFile),
            $manifest->dependencies,
            $manifest->version,
            ['in_footer' => true],
        );
        wp_add_inline_script(
            self::MOUNT,
            'window.joosCoreAdmin = ' . json_encode(
                ['restUrl' => rest_url(), 'nonce' => wp_create_nonce('wp_rest')],
                JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
            ) . ';',
            'before',
        );
        wp_enqueue_style('wp-components');
    }
}
