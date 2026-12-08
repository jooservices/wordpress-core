<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Module;

use JOOservices\Core\Adapter\WordPress\Module\WordPressModuleCatalog;
use JOOservices\Core\Adapter\WordPress\Module\WordPressModuleHook;
use JOOservices\Core\Module\ActiveModuleSet;
use JOOservices\Core\Module\ModuleRegistrar;
use JOOservices\Core\Tests\Unit\Module\HookRecorder;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WordPressModuleCatalogTest extends TestCase
{
    private string $directory = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 3) . '/Module/stubs/wordpress-hooks.php';
    }

    protected function setUp(): void
    {
        HookRecorder::reset();
        ActiveModuleSet::forget();
        $this->directory = sys_get_temp_dir() . '/joos-catalog-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        HookRecorder::reset();
        ActiveModuleSet::forget();

        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testTheCollectedRegistryIsWhatTheHashAndTheBootRead(): void
    {
        $manifest = $this->manifest('sample', '1.4.0');
        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (ModuleRegistrar $registrar) use (
            $manifest,
        ): void {
            $registrar->register('sample', $manifest);
        };

        WordPressModuleCatalog::collect();

        $registry = ActiveModuleSet::registry();
        self::assertNotNull($registry);
        self::assertSame(['sample'], $registry->keys());
        self::assertSame([['key' => 'sample', 'version' => '1.4.0']], ActiveModuleSet::identities());
        self::assertSame(1, HookRecorder::$fired[WordPressModuleHook::HOOK]);

        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (ModuleRegistrar $registrar): void {
            $registrar->register('late', '/missing.json');
        };
        WordPressModuleCatalog::collect();

        self::assertSame($registry, ActiveModuleSet::registry());
        self::assertSame(['sample'], $registry->keys());
        self::assertSame(1, HookRecorder::$fired[WordPressModuleHook::HOOK]);
    }

    public function testAHookThatAlreadyFiredIsLeftAlone(): void
    {
        HookRecorder::$fired[WordPressModuleHook::HOOK] = 1;

        WordPressModuleCatalog::collect();

        self::assertNull(ActiveModuleSet::registry());
    }

    public function testAThrowingListenerRemembersAnEmptyRegistry(): void
    {
        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (): void {
            throw new RuntimeException('registration exploded');
        };

        WordPressModuleCatalog::collect();

        $registry = ActiveModuleSet::registry();
        self::assertNotNull($registry);
        self::assertSame([], $registry->all());
        self::assertSame([], ActiveModuleSet::identities());
        self::assertSame([], ActiveModuleSet::services());
    }

    private function manifest(string $key, string $version): string
    {
        $path = $this->directory . '/' . $key . '.json';
        file_put_contents($path, json_encode([
            'key' => $key,
            'version' => $version,
        ], JSON_THROW_ON_ERROR));

        return $path;
    }
}
