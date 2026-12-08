<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container;

use JOOservices\Core\Container\DeclaredModules;
use PHPUnit\Framework\TestCase;

final class DeclaredModulesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/joos-declared-modules-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        $manifest = $this->root . '/joos-modules.json';

        if (is_file($manifest)) {
            unlink($manifest);
        }

        rmdir($this->root);
    }

    public function testAMissingFileIsNotAModuleList(): void
    {
        self::assertNull(DeclaredModules::read($this->root . '/joos-modules.json'));
    }

    public function testAManifestThatCannotBeTrustedIsNotAModuleList(): void
    {
        $manifests = [
            '{',
            'null',
            '[]',
            '{}',
            '{"modules":"invalid"}',
            '{"modules":[]}',
            '{"modules":[null]}',
            '{"modules":[{"name":false,"version":"1"}]}',
            '{"modules":[{"name":" ","version":"1"}]}',
            '{"modules":[{"name":"core","version":false}]}',
            '{"modules":[{"name":"core","version":" "}]}',
        ];

        foreach ($manifests as $manifest) {
            $this->write($manifest);

            self::assertNull(DeclaredModules::read($this->root . '/joos-modules.json'), $manifest);
        }
    }

    public function testAReadableManifestReturnsEachDeclaredModule(): void
    {
        $this->write('{"modules":{"jobs":{"name":"jobs","version":"1.2.0"},"core":{"name":"core","version":"0.1.0"}}}');

        self::assertSame(
            [
                ['name' => 'jobs', 'version' => '1.2.0'],
                ['name' => 'core', 'version' => '0.1.0'],
            ],
            DeclaredModules::read($this->root . '/joos-modules.json'),
        );
    }

    private function write(string $json): void
    {
        file_put_contents($this->root . '/joos-modules.json', $json);
    }
}
