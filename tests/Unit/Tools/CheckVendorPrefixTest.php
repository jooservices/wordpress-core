<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tools;

use PHPUnit\Framework\TestCase;

final class CheckVendorPrefixTest extends TestCase
{
    private const CHECK = __DIR__ . '/../../../tools/check-vendor-prefix';

    private const TARGET = 'JOOservices\\Core\\Vendor\\Opis\\';

    /**
     * @var list<string>
     */
    private array $trees = [];

    protected function tearDown(): void
    {
        foreach ($this->trees as $tree) {
            self::remove($tree);
        }

        $this->trees = [];
    }

    public function testPassesOnACleanPrefixedTree(): void
    {
        $tree = $this->tree();
        $this->write($tree . '/NOTICE', self::notice());
        $this->write($tree . '/vendor/opis/json-schema/LICENSE', "Apache License, Version 2.0\n");
        $this->write($tree . '/vendor/opis/json-schema/NOTICE', "Opis Json Schema\n");
        $this->write($tree . '/vendor/opis/json-schema/src/Validator.php', $this->namespaced('JsonSchema'));
        $this->write($tree . '/src/SchemaLoader.php', $this->imported('Validator'));
        $this->write($tree . '/jooservices-core.php', self::entry());
        $this->write($tree . '/vendor/psr/container/src/ContainerInterface.php', "<?php\n");

        [$code, $output] = $this->check($tree);

        self::assertSame(0, $code, $output);
        self::assertStringContainsString('PASS', $output);
    }

    public function testATreeWithoutThePsrContainerPackageIsRefused(): void
    {
        // Core's container implements Psr\Container\ContainerInterface, so a tree that does
        // not ship it cannot boot. The integration suite found exactly that after the
        // container landed: "Interface Psr\Container\ContainerInterface not found" inside
        // the site, with every structural check passing.
        $tree = $this->tree();
        $this->write($tree . '/NOTICE', self::notice());
        $this->write($tree . '/vendor/opis/json-schema/LICENSE', "Apache License, Version 2.0\n");
        $this->write($tree . '/vendor/opis/json-schema/NOTICE', "Opis Json Schema\n");
        $this->write($tree . '/vendor/opis/json-schema/src/Validator.php', $this->namespaced('JsonSchema'));
        $this->write($tree . '/src/SchemaLoader.php', $this->imported('Validator'));
        $this->write($tree . '/jooservices-core.php', self::entry());

        [$code, $output] = $this->check($tree);

        self::assertSame(1, $code, $output);
        self::assertStringContainsString('psr/container', $output);
    }

    public function testFailsWhenTheEntryFileIsMissing(): void
    {
        $tree = $this->tree();
        $this->write($tree . '/NOTICE', self::notice());
        $this->write($tree . '/vendor/opis/json-schema/LICENSE', "Apache License, Version 2.0\n");
        $this->write($tree . '/vendor/opis/json-schema/NOTICE', "Opis Json Schema\n");

        [$code, $output] = $this->check($tree);

        self::assertNotSame(0, $code);
        self::assertStringContainsString('jooservices-core.php', $output);
    }

    public function testFailsWhenTheEntryStillRequiresTheVendorAutoloader(): void
    {
        $tree = $this->tree();
        $this->write($tree . '/NOTICE', self::notice());
        $this->write($tree . '/vendor/opis/json-schema/LICENSE', "Apache License, Version 2.0\n");
        $this->write($tree . '/vendor/opis/json-schema/NOTICE', "Opis Json Schema\n");
        $this->write($tree . '/jooservices-core.php', self::vendorAutoloadEntry());

        [$code, $output] = $this->check($tree);

        self::assertNotSame(0, $code);
        self::assertStringContainsString('vendor/autoload.php', $output);
    }

    public function testFailsWhenTheOriginalNamespaceRemains(): void
    {
        $tree = $this->tree();
        $this->write($tree . '/NOTICE', self::notice());
        $this->write($tree . '/vendor/opis/json-schema/LICENSE', "Apache License, Version 2.0\n");
        $this->write($tree . '/vendor/opis/json-schema/NOTICE', "Opis Json Schema\n");
        $this->write($tree . '/vendor/opis/json-schema/src/Validator.php', "<?php namespace Opis\\JsonSchema;\n");

        [$code, $output] = $this->check($tree);

        self::assertNotSame(0, $code);
        self::assertStringContainsString('Validator.php', $output);
    }

    public function testFailsWhenNoNoticeIsPresent(): void
    {
        $tree = $this->tree();
        $this->write($tree . '/vendor/opis/json-schema/LICENSE', "Apache License, Version 2.0\n");

        [$code, $output] = $this->check($tree);

        self::assertNotSame(0, $code);
        self::assertStringContainsString('NOTICE', $output);
    }

    public function testFailsWhenNoLicenseIsPresent(): void
    {
        $tree = $this->tree();
        $this->write($tree . '/NOTICE', self::notice());

        [$code, $output] = $this->check($tree);

        self::assertNotSame(0, $code);
        self::assertStringContainsString('LICENSE', $output);
    }

    public function testFailsWhenTheNoticeDoesNotStateThePrefixing(): void
    {
        $tree = $this->tree();
        $this->write($tree . '/NOTICE', "No statement here.\n");
        $this->write($tree . '/vendor/opis/json-schema/LICENSE', "Apache License, Version 2.0\n");

        [$code, $output] = $this->check($tree);

        self::assertNotSame(0, $code);
        self::assertStringContainsString('prefixed', $output);
    }

    public function testFailsWhenThePrefixingToolIsPresent(): void
    {
        $tree = $this->tree();
        $this->write($tree . '/NOTICE', self::notice());
        $this->write($tree . '/vendor/opis/json-schema/LICENSE', "Apache License, Version 2.0\n");
        $this->write($tree . '/vendor/humbug/php-scoper/bin/php-scoper', "<?php\n");

        [$code, $output] = $this->check($tree);

        self::assertNotSame(0, $code);
        self::assertStringContainsString('php-scoper', $output);
    }

    private static function notice(): string
    {
        return 'The namespaces of the bundled Opis packages were prefixed to '
            . self::TARGET . " at build time.\n";
    }

    private static function entry(): string
    {
        return "<?php\n\n/**\n * Plugin Name: JOOservices WordPress Core\n * Version: 0.1.0\n"
            . " * Text Domain: jooservices-core\n */\n\n\$autoload = __DIR__ . '/autoload.php';\n";
    }

    private static function vendorAutoloadEntry(): string
    {
        return "<?php\n\n/**\n * Plugin Name: JOOservices WordPress Core\n * Version: 0.1.0\n"
            . " * Text Domain: jooservices-core\n */\n\n\$autoload = __DIR__ . '/vendor/autoload.php';\n";
    }

    private function namespaced(string $package): string
    {
        return '<?php namespace ' . self::TARGET . $package . ";\n";
    }

    private function imported(string $class): string
    {
        return '<?php use ' . self::TARGET . $class . ";\n";
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function check(string $tree): array
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::CHECK) . ' ' . escapeshellarg($tree);
        $output = [];
        $code = 0;
        exec($command . ' 2>&1', $output, $code);

        return [$code, implode("\n", $output)];
    }

    private function tree(): string
    {
        $tree = sys_get_temp_dir() . '/vendor-prefix-check-' . bin2hex(random_bytes(8));

        if (!mkdir($tree, 0777, true) && !is_dir($tree)) {
            self::fail('Could not create the fixture directory.');
        }

        $this->trees[] = $tree;

        return $tree;
    }

    private function write(string $path, string $contents): void
    {
        $dir = dirname($path);

        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            self::fail('Could not create the fixture directory.');
        }

        file_put_contents($path, $contents);
    }

    private static function remove(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $child = $path . '/' . $item;

            if (is_dir($child) && !is_link($child)) {
                self::remove($child);
            } else {
                unlink($child);
            }
        }

        rmdir($path);
    }
}
