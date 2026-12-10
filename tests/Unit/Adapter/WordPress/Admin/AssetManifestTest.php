<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Admin;

use JOOservices\Core\Adapter\WordPress\Admin\AssetManifest;
use PHPUnit\Framework\TestCase;

/**
 * The manifest the JavaScript build writes beside the bundle: which WordPress script
 * handles the bundle needs and the version that makes a browser fetch a changed file.
 */
final class AssetManifestTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/joos-asset-manifest-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testItReadsTheHandlesAndTheVersionTheBuildWrote(): void
    {
        file_put_contents(
            $this->directory . '/index.asset.php',
            "<?php return array('dependencies' => array('wp-components', 'wp-data'), 'version' => 'abc123');",
        );

        $manifest = AssetManifest::read($this->directory . '/index.asset.php');

        self::assertNotNull($manifest);
        self::assertSame(['wp-components', 'wp-data'], $manifest->dependencies);
        self::assertSame('abc123', $manifest->version);
    }

    public function testABuildThatWasNeverRunHasNoManifest(): void
    {
        self::assertNull(AssetManifest::read($this->directory . '/index.asset.php'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function manifestsTheBuildWouldNeverWrite(): array
    {
        return [
            'not an array' => ["<?php return 'text';"],
            'no dependencies' => ["<?php return array('version' => 'abc');"],
            'dependencies that are not a list of text' => [
                "<?php return array('dependencies' => array(1, 2), 'version' => 'abc');",
            ],
            'dependencies named by key rather than listed' => [
                "<?php return array('dependencies' => array('named' => 'wp-data'), 'version' => 'abc');",
            ],
            'no version' => ["<?php return array('dependencies' => array('wp-data'));"],
            'a version that is empty' => ["<?php return array('dependencies' => array('wp-data'), 'version' => '');"],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('manifestsTheBuildWouldNeverWrite')]
    public function testAFileThatIsNotAManifestIsTreatedAsNoManifestRatherThanGuessedAt(string $contents): void
    {
        // Enqueueing with a guessed list of dependencies would load a script before the
        // packages it needs, and the page would fail in the browser instead of saying why.
        file_put_contents($this->directory . '/index.asset.php', $contents);

        self::assertNull(AssetManifest::read($this->directory . '/index.asset.php'));
    }
}
