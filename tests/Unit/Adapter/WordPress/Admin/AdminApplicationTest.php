<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Admin;

use JOOservices\Core\Adapter\WordPress\Admin\AdminApplication;
use JOOservices\Core\Tests\Unit\Fixtures\AdminProbe;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The page that carries the admin application: one menu entry for a caller who may read
 * the installation, an element to mount into, and the built bundle with what it needs.
 *
 * What WordPress does with a menu page is proved on a real site; here the calls it would
 * receive are recorded and read.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminApplicationTest extends TestCase
{
    private string $build;

    protected function setUp(): void
    {
        // Declares global functions, so it is loaded inside the test's own process.
        require_once __DIR__ . '/../../../Fixtures/wordpress-admin.php';
        $this->build = sys_get_temp_dir() . '/joos-admin-build-' . bin2hex(random_bytes(4));
        mkdir($this->build);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->build . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->build);
    }

    public function testItHooksTheMenuAndTheScriptsOfTheAdmin(): void
    {
        $application = new AdminApplication('/plugin/jooservices-core.php', $this->build);

        $application->register();

        self::assertSame(
            [
                ['admin_menu', [$application, 'addMenu'], 10, 1],
                ['admin_enqueue_scripts', [$application, 'enqueue'], 10, 1],
            ],
            AdminProbe::$actions,
        );
    }

    public function testAC1TheMenuIsOfferedToACallerWhoMayManageTheSiteAndOnlyToThem(): void
    {
        (new AdminApplication('/plugin/jooservices-core.php', $this->build))->addMenu();

        self::assertCount(1, AdminProbe::$menuPages);
        $page = AdminProbe::$menuPages[0];
        self::assertSame('JOOS Core', $page['title']);
        self::assertSame('JOOS Core', $page['menu']);
        // WordPress hides the entry from a caller without this right and refuses the page
        // to one who types its address, which is the refusal the page itself never has to
        // write.
        self::assertSame('manage_options', $page['capability']);
        self::assertSame('joos-core', $page['slug']);
    }

    public function testThePageHoldsOnlyTheElementTheApplicationMountsInto(): void
    {
        $this->writeManifest();
        $application = new AdminApplication('/plugin/jooservices-core.php', $this->build);

        ob_start();
        $application->render();
        $html = (string) ob_get_clean();

        // No data in the markup: the application reads its data through the API, so a
        // server-rendered page that carried it would be a second source of the same facts.
        self::assertStringContainsString('<div id="joos-core-admin"></div>', $html);
        self::assertStringNotContainsString('The admin application has not been built', $html);
    }

    public function testAPageWhoseBundleWasNeverBuiltSaysSoInsteadOfShowingAnEmptyPage(): void
    {
        $application = new AdminApplication('/plugin/jooservices-core.php', $this->build);

        ob_start();
        $application->render();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('The admin application has not been built', $html);
        self::assertStringContainsString('npm run build', $html);
    }

    public function testNothingIsLoadedOnAnyOtherPageOfTheAdmin(): void
    {
        $this->writeManifest();
        $application = new AdminApplication('/plugin/jooservices-core.php', $this->build);
        $application->addMenu();

        $application->enqueue('edit.php');
        $application->enqueue('toplevel_page_something-else');

        self::assertSame([], AdminProbe::$scripts);
        self::assertSame([], AdminProbe::$styles);
    }

    public function testNothingIsLoadedBeforeTheMenuHasBeenAdded(): void
    {
        $this->writeManifest();
        $application = new AdminApplication('/plugin/jooservices-core.php', $this->build);

        $application->enqueue('toplevel_page_joos-core');

        self::assertSame([], AdminProbe::$scripts);
    }

    public function testAC3TheBundleIsLoadedAfterTheWordPressPackagesItWasBuiltAgainst(): void
    {
        $this->writeManifest();
        $application = new AdminApplication('/plugin/jooservices-core.php', $this->build);
        $application->addMenu();

        $application->enqueue('toplevel_page_joos-core');

        self::assertCount(1, AdminProbe::$scripts);
        $script = AdminProbe::$scripts[0];
        self::assertSame('joos-core-admin', $script['handle']);
        self::assertSame(
            'https://example.test/wp-content/plugins/jooservices-core/build/assets/index.js',
            $script['src'],
        );
        // The handles come from the manifest the build wrote, not from a list kept here.
        self::assertSame(
            ['react-jsx-runtime', 'wp-components', 'wp-data', 'wp-element', 'wp-i18n'],
            $script['deps'],
        );
        self::assertSame('00281e3e02a0639b5ae9', $script['version']);
        self::assertSame(['in_footer' => true], $script['args']);
        // The components bring their own stylesheet, which WordPress also provides.
        self::assertSame(['wp-components'], AdminProbe::$styles);
    }

    public function testTheApplicationIsHandedTheRestRootAndTheNonceOfTheSessionAndNothingElse(): void
    {
        $this->writeManifest();
        AdminProbe::$restUrl = 'https://example.test/?rest_route=/';
        $application = new AdminApplication('/plugin/jooservices-core.php', $this->build);
        $application->addMenu();

        $application->enqueue('toplevel_page_joos-core');

        self::assertCount(1, AdminProbe::$inlineScripts);
        $inline = AdminProbe::$inlineScripts[0];
        self::assertSame('joos-core-admin', $inline['handle']);
        // Before the bundle, which reads it as it starts.
        self::assertSame('before', $inline['position']);
        self::assertSame(['wp_rest'], AdminProbe::$nonceActions);
        self::assertSame(
            'window.joosCoreAdmin = {"restUrl":"https:\/\/example.test\/?rest_route=\/",'
            . '"nonce":"nonce-of-the-session"};',
            $inline['data'],
        );
    }

    public function testNothingThatCouldCloseTheScriptTagIsPrintedInsideIt(): void
    {
        $this->writeManifest();
        AdminProbe::$restUrl = 'https://example.test/</script><script>alert(1)</script>';
        $application = new AdminApplication('/plugin/jooservices-core.php', $this->build);
        $application->addMenu();

        $application->enqueue('toplevel_page_joos-core');

        $data = AdminProbe::$inlineScripts[0]['data'] ?? '';
        self::assertStringNotContainsString('</script>', $data);
        self::assertStringNotContainsString('<script>', $data);
    }

    public function testAPageWhoseBundleWasNeverBuiltEnqueuesNothingRatherThanABrokenScript(): void
    {
        $application = new AdminApplication('/plugin/jooservices-core.php', $this->build);
        $application->addMenu();

        $application->enqueue('toplevel_page_joos-core');

        self::assertSame([], AdminProbe::$scripts);
        self::assertSame([], AdminProbe::$inlineScripts);
        self::assertSame([], AdminProbe::$styles);
    }

    private function writeManifest(): void
    {
        file_put_contents(
            $this->build . '/index.asset.php',
            "<?php return array('dependencies' => array('react-jsx-runtime', 'wp-components', 'wp-data', "
            . "'wp-element', 'wp-i18n'), 'version' => '00281e3e02a0639b5ae9');",
        );
    }
}
