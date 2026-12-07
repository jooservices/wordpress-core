<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Adapter\WordPress\Module\WordPressModuleHook;
use JOOservices\Core\Module\ModuleRegistrar;
use JOOservices\Core\Module\ModuleRegistryException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WordPressModuleHookTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once __DIR__ . '/stubs/wordpress-hooks.php';
    }

    protected function setUp(): void
    {
        HookRecorder::reset();
    }

    public function testTheHookIsNamedForTheJoosCoreNamespace(): void
    {
        self::assertSame('joos_core/register_modules', WordPressModuleHook::HOOK);
    }

    public function testModulesRegisteredByTwoPluginsAreCollectedFromOneFiring(): void
    {
        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (ModuleRegistrar $registrar): void {
            $registrar->register('billing', '/plugins/a/joos-module.json');
        };
        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (ModuleRegistrar $registrar): void {
            $registrar->register('shipping', '/plugins/b/joos-module.json');
        };

        $registry = (new WordPressModuleHook())->collect();

        self::assertSame(['billing', 'shipping'], $registry->keys());
        self::assertSame(1, HookRecorder::$fired[WordPressModuleHook::HOOK]);
    }

    public function testTheSameKeyFromTwoPluginsIsRefusedWithTheDuplicateNamed(): void
    {
        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (ModuleRegistrar $registrar): void {
            $registrar->register('billing', '/plugins/a/joos-module.json');
        };
        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (ModuleRegistrar $registrar): void {
            $registrar->register('billing', '/plugins/b/joos-module.json');
        };

        $this->expectException(ModuleRegistryException::class);
        $this->expectExceptionMessage('Module "billing" is already registered from "/plugins/a/joos-module.json"');

        (new WordPressModuleHook())->collect();
    }

    public function testARegistrarKeptPastTheHookCannotAddAfterBoot(): void
    {
        $kept = null;
        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (
            ModuleRegistrar $registrar,
        ) use (&$kept): void {
            $kept = $registrar;
            $registrar->register('billing', '/plugins/a/joos-module.json');
        };

        $registry = (new WordPressModuleHook())->collect();

        self::assertInstanceOf(ModuleRegistrar::class, $kept);
        $this->expectException(ModuleRegistryException::class);

        try {
            $kept->register('late', '/plugins/late/joos-module.json');
        } finally {
            self::assertSame(['billing'], $registry->keys());
        }
    }

    public function testAListenerThatThrowsLeavesNoOpenRegistrarBehind(): void
    {
        $kept = null;
        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (
            ModuleRegistrar $registrar,
        ) use (&$kept): void {
            $kept = $registrar;

            throw new RuntimeException('listener failed');
        };

        try {
            (new WordPressModuleHook())->collect();
            self::fail('The listener failure should have reached the caller.');
        } catch (RuntimeException $exception) {
            self::assertSame('listener failed', $exception->getMessage());
        }

        self::assertInstanceOf(ModuleRegistrar::class, $kept);
        $this->expectException(ModuleRegistryException::class);
        $kept->register('late', '/plugins/late/joos-module.json');
    }

    public function testTheHookFiresOnceEvenWithAnotherHookObject(): void
    {
        (new WordPressModuleHook())->collect();

        try {
            (new WordPressModuleHook())->collect();
            self::fail('A second collection must be refused.');
        } catch (ModuleRegistryException $exception) {
            self::assertSame(ModuleRegistryException::CODE_CLOSED, $exception->errorCode());
            self::assertSame(
                'The hook "joos_core/register_modules" has already fired; modules are collected once.',
                $exception->getMessage(),
            );
        }

        self::assertSame(1, HookRecorder::$fired[WordPressModuleHook::HOOK]);
    }
}
