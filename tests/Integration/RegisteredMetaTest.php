<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * JOOWP-129 on a disposable WordPress: a module declares a meta key with its schema, a
 * conforming write is stored, a write that breaks the schema is refused with the field
 * path, and the key is reported as registered by meta.list@v1.
 *
 * The declaration takes effect while the modules boot, so the module is registered the
 * way a real one is: a must-use plugin that answers the hook Core fires.
 */
final class RegisteredMetaTest extends TestCase
{
    private const MU_DIRECTORY = '/var/www/html/wp-content/mu-plugins';

    private const MODULE_DIRECTORY = '/var/www/html/wp-content/joos-meta-module';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        Site::activatePlugin();
        Site::evaluate(self::writeModule());
    }

    public static function tearDownAfterClass(): void
    {
        Site::evaluate(
            "@unlink('" . self::MU_DIRECTORY . "/joos-meta-module.php');\n"
            . "@unlink('" . self::MODULE_DIRECTORY . "/billing.json');\n"
            . "@rmdir('" . self::MODULE_DIRECTORY . "');\njoos_result([]);",
        );
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAC1AndAC3ADeclaredKeyIsRegisteredAndListedAsSuch(): void
    {
        $result = Site::evaluate(self::useIt());

        self::assertSame('active', $result['moduleState'] ?? null, (string) json_encode($result));
        // AC3: WordPress itself knows the key, which is what meta.list reads.
        self::assertTrue($result['registeredWithWordPress'] ?? null);
        self::assertTrue($result['listedAsRegistered'] ?? null);
    }

    public function testAC2AWriteThatBreaksTheDeclaredSchemaIsRefusedWithTheFieldPath(): void
    {
        $result = Site::evaluate(self::useIt());

        // A conforming value is stored, and WordPress holds it.
        self::assertArrayHasKey('conformingCode', $result);
        self::assertNull($result['conformingCode'], (string) json_encode($result));
        // WordPress hands a meta value back as a string whatever the declared type is;
        // what matters here is that the write landed.
        self::assertSame('42', $result['stored'] ?? null);

        // A value the declared schema refuses never reaches the handler.
        self::assertSame('joos.validation_failed', $result['brokenCode'] ?? null);
        self::assertSame(['/value'], $result['brokenPaths'] ?? null);
        self::assertSame('42', $result['storedAfterRefusal'] ?? null);
    }

    public function testAC3TheOpenApiDocumentCarriesTheDeclaredSchemas(): void
    {
        $document = json_decode(
            (string) file_get_contents(dirname(__DIR__, 2) . '/contracts/openapi.json'),
            true,
        );

        self::assertIsArray($document);
        $components = $document['components'] ?? null;
        self::assertIsArray($components);
        $all = $components['schemas'] ?? null;
        self::assertIsArray($all);
        $declared = $all['DeclaredMetaValueSchemas'] ?? null;
        self::assertIsArray($declared);
        $schemas = $declared['properties'] ?? null;
        self::assertIsArray($schemas);
        // Core's own declaration is in the document a client generates from.
        self::assertSame(
            ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
            $schemas['post/joos_priority'] ?? null,
        );
    }

    /**
     * The module and the must-use plugin that registers it, written once for the class.
     */
    private static function writeModule(): string
    {
        $directory = self::MODULE_DIRECTORY;
        $loader = self::MU_DIRECTORY . '/joos-meta-module.php';
        $source = "<?php\nadd_action('joos_core/register_modules', static function (\$registrar): void {\n"
            . "    \$registrar->register('billing', '{$directory}/billing.json');\n});\n";

        return "require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';\n"
            . "\$version = \\JOOservices\\Core\\Module\\SemVer::parse("
            . "\\JOOservices\\Core\\Module\\CoreVersion::fromPluginHeader("
            . "WP_PLUGIN_DIR . '/jooservices-core/jooservices-core.php'));\n"
            . "if (!is_dir('{$directory}')) { mkdir('{$directory}', 0777, true); }\n"
            . "file_put_contents('{$directory}/billing.json', json_encode([\n"
            . "    'key' => 'billing', 'version' => '1.0.0',\n"
            . "    'core' => '^' . \$version->major . '.' . \$version->minor,\n"
            . "    'requires' => ['php' => '^8.3'],\n"
            . "    'owns' => ['tables' => [], 'meta' => [[\n"
            . "        'key' => 'invoice_total', 'object_type' => 'post', 'single' => true,\n"
            . "        'schema' => ['type' => 'integer', 'minimum' => 1],\n"
            . "    ]]],\n"
            . "    'capabilities' => [],\n"
            . "]));\n"
            . 'file_put_contents(' . var_export($loader, true) . ', ' . var_export($source, true) . ");\n"
            . "chmod(" . var_export($loader, true) . ", 0644);\n"
            . "\\JOOservices\\Core\\Adapter\\WordPress\\Activation::activate();\n"
            . "\\JOOservices\\Core\\Kernel\\Kernel::container()->get("
            . "\\JOOservices\\Core\\Persistence\\Repository\\ModuleStateRepository::class)->remove('billing');\n"
            . "joos_result(['written' => true]);";
    }

    /**
     * A later request: the module has booted, so the key is registered and its schema is
     * what a write is judged against.
     */
    private static function useIt(): string
    {
        return <<<'PHP'
        require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';

        use JOOservices\Core\Capability\Contract\CapabilityKey;
        use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
        use JOOservices\Core\Kernel\Kernel;
        use JOOservices\Core\Persistence\Repository\ModuleStateRepository;

        define('WP_CLI', true);
        wp_set_current_user(1);

        $out = [];
        $states = Kernel::container()->get(ModuleStateRepository::class);
        $state = $states->find('billing');
        $out['moduleState'] = $state['state'] ?? null;
        $out['moduleError'] = $state['message'] ?? '';
        $out['registeredWithWordPress'] = array_key_exists(
            'invoice_total',
            get_registered_meta_keys('post'),
        );

        $post = wp_insert_post(['post_title' => 'JOOWP-129', 'post_status' => 'draft']);
        $dispatcher = Kernel::container()->get(CapabilityDispatcher::class);

        $conforming = $dispatcher->dispatch(CapabilityKey::fromString('meta.set@v1'), [
            'object_type' => 'post',
            'object_id' => $post,
            'key' => 'invoice_total',
            'value' => 42,
        ]);
        $out['conformingCode'] = $conforming->problemCode;
        $out['stored'] = get_post_meta($post, 'invoice_total', true);

        $broken = $dispatcher->dispatch(CapabilityKey::fromString('meta.set@v1'), [
            'object_type' => 'post',
            'object_id' => $post,
            'key' => 'invoice_total',
            'value' => 'not a number',
        ]);
        $out['brokenCode'] = $broken->problemCode;
        $out['brokenPaths'] = array_map(
            static fn ($error): string => $error->path(),
            $broken->fieldErrors,
        );
        $out['storedAfterRefusal'] = get_post_meta($post, 'invoice_total', true);

        $listed = $dispatcher->dispatch(CapabilityKey::fromString('meta.list@v1'), [
            'object_type' => 'post',
            'object_id' => $post,
        ]);
        foreach (($listed->body['items'] ?? []) as $entry) {
            if (($entry['key'] ?? null) === 'invoice_total') {
                $out['listedAsRegistered'] = $entry['registered'] ?? null;
            }
        }

        wp_delete_post($post, true);
        joos_result($out);
        PHP;
    }
}
