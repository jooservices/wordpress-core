<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Module\ClaimLedger;
use JOOservices\Core\Module\ManifestException;
use JOOservices\Core\Module\ModuleRegistrar;
use JOOservices\Core\Module\ModuleRegistryValidator;
use PHPUnit\Framework\TestCase;

final class ModuleRegistryValidatorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/joos-registry-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $path) {
            unlink($path);
        }

        rmdir($this->directory);
    }

    public function testEveryCollectedModuleIsValidatedAndReturnedInRegistrationOrder(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', $this->manifest('billing', ['joos_billing_invoices']));
        $registrar->register('shipping', $this->manifest('shipping', ['joos_shipping_labels']));

        $manifests = $this->validator()->validate($registrar->close());

        self::assertSame(['billing', 'shipping'], array_map(static fn($m) => $m->key, $manifests));
    }

    public function testACollectedModuleWithABadManifestIsRefusedOnlyWhenValidationRuns(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', $this->manifest('billing', [], 'core', '^99.0'));
        $registry = $registrar->close();

        // Collection accepted it: judging the manifest is the validator's job, and it comes second.
        self::assertSame(['billing'], $registry->keys());

        $this->expectException(ManifestException::class);
        $this->expectExceptionMessage('Core range "^99.0"');
        $this->validator()->validate($registry);
    }

    public function testTwoModulesClaimingTheSameTableAreCaughtAcrossModules(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', $this->manifest('billing', ['joos_shared']));
        $registrar->register('shipping', $this->manifest('shipping', ['joos_shared']));

        try {
            $this->validator()->validate($registrar->close());
            self::fail('The second claim on joos_shared should have been refused.');
        } catch (ManifestException $exception) {
            self::assertSame(ManifestException::CODE_TABLE_COLLISION, $exception->errorCode());
            self::assertSame(
                'Table "joos_shared" is already owned by "billing"; "shipping" cannot claim it.',
                $exception->getMessage(),
            );
        }
    }

    public function testAManifestWhoseKeyIsNotTheRegisteredKeyIsRefused(): void
    {
        $registrar = new ModuleRegistrar();
        $registrar->register('billing', $this->manifest('invoicing', []));

        try {
            $this->validator()->validate($registrar->close());
            self::fail('The key mismatch should have been refused.');
        } catch (ManifestException $exception) {
            self::assertSame(ManifestException::CODE_MALFORMED, $exception->errorCode());
            self::assertSame(
                'Module "billing" registered a manifest whose key is "invoicing".',
                $exception->getMessage(),
            );
        }
    }

    public function testAnEmptyRegistryValidatesToNothing(): void
    {
        self::assertSame([], $this->validator()->validate((new ModuleRegistrar())->close()));
    }

    private function validator(): ModuleRegistryValidator
    {
        return new ModuleRegistryValidator(new CapabilityRegistry(), '1.0.0', ClaimLedger::core());
    }

    /**
     * @param list<string> $tables
     */
    private function manifest(string $key, array $tables, string $field = 'core', string $value = '*'): string
    {
        $payload = [
            'key' => $key,
            'version' => '1.0.0',
            'core' => '*',
            'requires' => ['php' => '^8.3', 'modules' => []],
            'owns' => ['tables' => $tables],
            'capabilities' => [],
        ];
        $payload[$field] = $value;
        $file = $this->directory . '/' . $key . '-' . bin2hex(random_bytes(3)) . '.json';
        file_put_contents($file, json_encode($payload, JSON_THROW_ON_ERROR));

        return $file;
    }
}
