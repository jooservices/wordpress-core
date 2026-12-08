<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Module\ActiveModuleSet;
use JOOservices\Core\Module\ModuleRegistrar;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Clock;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ActiveModuleSetTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        ActiveModuleSet::forget();
        $this->root = sys_get_temp_dir() . '/joos-active-modules-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        ActiveModuleSet::forget();
        $this->remove($this->root);
    }

    public function testNothingCollectedContributesNoIdentityAndNoService(): void
    {
        self::assertNull(ActiveModuleSet::registry());
        self::assertSame([], ActiveModuleSet::identities());
        self::assertSame([], ActiveModuleSet::services());
    }

    public function testAModuleWithoutAReadableManifestDoesNotChangeTheSet(): void
    {
        $this->remember('sample', $this->root . '/missing.json');

        self::assertSame([], ActiveModuleSet::identities());
        self::assertSame([], ActiveModuleSet::services());
    }

    public function testAManifestWhoseKeyOrVersionCannotBeTrustedIsIgnored(): void
    {
        $cases = [
            '{',
            'null',
            '[1]',
            '{"version":"1.0.0"}',
            '{"key":1,"version":"1.0.0"}',
            '{"key":"other","version":"1.0.0"}',
            '{"key":"sample","version":1}',
            '{"key":"sample","version":" "}',
            '{"key":"sample"}',
        ];

        foreach ($cases as $json) {
            ActiveModuleSet::forget();
            $this->remember('sample', $this->write('sample/joos-module.json', $json));

            self::assertSame([], ActiveModuleSet::identities(), $json);
            self::assertSame([], ActiveModuleSet::services(), $json);
        }
    }

    public function testAnActiveModuleContributesItsKeyVersionAndServices(): void
    {
        $billing = $this->write('billing/joos-module.json', '{"key":"billing","version":"2.0.0"}');
        $sample = $this->write('sample/joos-module.json', '{"key":"sample","version":"1.4.0"}');
        $this->write('sample/joos-services.php', <<<'PHP'
        <?php

        declare(strict_types=1);

        use JOOservices\Core\Container\ServiceDefinition;
        use JOOservices\Core\Tests\Unit\Container\Fixtures\Clock;

        return [
            new ServiceDefinition(Clock::class, Clock::class),
            new ServiceDefinition('sample.other', Clock::class),
        ];
        PHP);
        $registrar = new ModuleRegistrar();
        $registrar->register('sample', $sample);
        $registrar->register('billing', $billing);
        ActiveModuleSet::remember($registrar->close());

        $identities = ActiveModuleSet::identities();
        usort(
            $identities,
            static fn (array $a, array $b): int => [$a['key'], $a['version']] <=> [$b['key'], $b['version']],
        );

        self::assertSame(
            [
                ['key' => 'billing', 'version' => '2.0.0'],
                ['key' => 'sample', 'version' => '1.4.0'],
            ],
            $identities,
        );
        $first = array_map(
            static fn (ServiceDefinition $service): string => $service->id,
            ActiveModuleSet::services(),
        );
        // A second read has to include the file again. require_once would return
        // true the second time and the module would contribute nothing.
        $second = array_map(
            static fn (ServiceDefinition $service): string => $service->id,
            ActiveModuleSet::services(),
        );
        self::assertSame([Clock::class, 'sample.other'], $first);
        self::assertSame($first, $second);
    }

    public function testServicesThatAreNotAListOfDefinitionsAreIgnored(): void
    {
        $cases = [
            null,
            "<?php\ndeclare(strict_types=1);\nreturn 'nope';\n",
            "<?php\ndeclare(strict_types=1);\nreturn null;\n",
            "<?php\ndeclare(strict_types=1);\nreturn [];\n",
            "<?php\ndeclare(strict_types=1);\nreturn [new stdClass()];\n",
            <<<'PHP'
            <?php

            declare(strict_types=1);

            use JOOservices\Core\Container\ServiceDefinition;
            use JOOservices\Core\Tests\Unit\Container\Fixtures\Clock;

            return [new ServiceDefinition(Clock::class, Clock::class), 'nope'];
            PHP,
            "<?php\ndeclare(strict_types=1);\nthrow new RuntimeException('services exploded');\n",
        ];

        foreach ($cases as $index => $source) {
            ActiveModuleSet::forget();
            $directory = $this->root . '/case-' . $index;
            mkdir($directory);
            $manifest = $directory . '/joos-module.json';
            file_put_contents($manifest, '{"key":"sample","version":"1.4.0"}');

            if (is_string($source)) {
                file_put_contents($directory . '/joos-services.php', $source);
            }

            $this->remember('sample', $manifest);

            self::assertSame([['key' => 'sample', 'version' => '1.4.0']], ActiveModuleSet::identities());
            self::assertSame([], ActiveModuleSet::services(), (string) $index);
        }
    }

    public function testAModuleWithoutAnIdentityContributesNoServicesEvenWhenItsServiceFileThrows(): void
    {
        $this->write(
            'sample/joos-services.php',
            "<?php\ndeclare(strict_types=1);\nthrow new RuntimeException('services exploded');\n",
        );
        $this->remember('sample', $this->root . '/sample/missing.json');

        self::assertSame([], ActiveModuleSet::identities());
        self::assertSame([], ActiveModuleSet::services());
    }

    public function testForgetDropsTheSetSoALaterBootDoesNotHashIt(): void
    {
        $this->remember('sample', $this->write('sample/joos-module.json', '{"key":"sample","version":"1.4.0"}'));
        self::assertNotNull(ActiveModuleSet::registry());

        ActiveModuleSet::forget();

        self::assertNull(ActiveModuleSet::registry());
        self::assertSame([], ActiveModuleSet::identities());
    }

    private function remember(string $key, string $manifest): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register($key, $manifest);
        ActiveModuleSet::remember($registrar->close());
    }

    private function write(string $path, string $contents): string
    {
        $file = $this->root . '/' . $path;
        $directory = dirname($file);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create ' . $directory);
        }

        file_put_contents($file, $contents);

        return $file;
    }

    private function remove(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . '/' . $entry;
            is_dir($path) ? $this->remove($path) : unlink($path);
        }

        rmdir($directory);
    }
}
