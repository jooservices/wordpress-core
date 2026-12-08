<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use InvalidArgumentException;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Registry\UnknownCapabilityException;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Meta\MetaCapabilities;
use JOOservices\Core\Meta\MetaKeyDeclaration;
use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Schedule\ScheduleInterval;
use JsonException;
use stdClass;
use Throwable;

/**
 * Refuses a joos-module.json that would claim the wrong Core or something
 * already owned. The running Core version is passed in; CoreVersion reads it
 * from the plugin header so this class does not keep a version of its own.
 */
final class ManifestValidator
{
    private SemVer $running;

    private string $coreVersion;

    public function __construct(
        private CapabilityRegistry $registry,
        string $coreVersion,
        private ClaimLedger $claims,
        private ?SchemaValidator $values = null,
    ) {
        try {
            $this->running = SemVer::parse($coreVersion);
        } catch (InvalidArgumentException $exception) {
            $this->refuse(
                sprintf(ManifestException::RUNNING_CORE, $coreVersion),
                ManifestException::CODE_MALFORMED,
                $exception,
            );
        }

        $this->coreVersion = $coreVersion;
    }

    /**
     * The version the manifest declares, without accepting the rest of it.
     * A failed module is skipped by comparing this with the recorded version, and
     * that comparison has to happen before boot, because boot is what throws.
     */
    public function version(string $manifestFile): string
    {
        return $this->stringField($this->read($manifestFile), 'version');
    }

    public function boot(string $manifestFile): ModuleManifest
    {
        $data = $this->read($manifestFile);
        $key = $this->stringField($data, 'key');
        $version = $this->stringField($data, 'version');
        $core = $this->stringField($data, 'core');
        $requires = $this->objectField($data, 'requires');
        $php = $this->stringField($requires, 'php', 'requires.php');
        $modules = $this->optionalListField($requires, 'modules', 'requires.modules');
        $owns = $this->objectField($data, 'owns');
        $tables = $this->listField($owns, 'tables', 'owns.tables');
        $meta = $this->metaField($owns);
        $schedules = $this->scheduleField($owns);
        $capabilities = $this->listField($data, 'capabilities');

        $this->rejectUnknown($data, $this->rootNames(), '');
        $this->rejectUnknown($requires, $this->childNames('requires'), 'requires');
        $this->rejectUnknown($owns, $this->childNames('owns'), 'owns');

        $this->assertKey($key);
        $this->assertVersion($version);
        $coreRange = $this->parseRange($core, 'core');
        $this->parseRange($php, 'requires.php');
        $this->assertModules($modules);
        $this->assertCapabilities($capabilities);
        $this->assertTables($tables);
        $this->assertMeta($meta);
        $this->assertCore($coreRange, $core);
        $this->assertCapabilityClaims($capabilities, $key);
        $this->assertTableClaims($tables, $key);
        $this->assertMetaClaims($meta, $key);
        $this->assertScheduleClaims($schedules, $key);

        return new ModuleManifest(
            $key,
            $version,
            $core,
            $php,
            $capabilities,
            $tables,
            $modules,
            $meta,
            $schedules,
        );
    }

    private function read(string $manifestFile): stdClass
    {
        // A directory can be read as an empty string, which is not a manifest.
        if (!is_file($manifestFile)) {
            $this->refuse(sprintf(ManifestException::UNREADABLE, $manifestFile), ManifestException::CODE_MALFORMED);
        }

        $contents = @file_get_contents($manifestFile);

        if ($contents === false) {
            $this->refuse(sprintf(ManifestException::UNREADABLE, $manifestFile), ManifestException::CODE_MALFORMED);
        }

        try {
            $decoded = json_decode($contents, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->refuse(ManifestException::NOT_JSON, ManifestException::CODE_MALFORMED, $exception);
        }

        if (!$decoded instanceof stdClass) {
            $this->refuse(sprintf(ManifestException::FIELD_TYPE, 'manifest'), ManifestException::CODE_MALFORMED);
        }

        return $decoded;
    }

    private function stringField(stdClass $object, string $name, ?string $label = null): string
    {
        $label ??= $name;

        if (!property_exists($object, $name)) {
            $this->refuse(sprintf(ManifestException::FIELD_REQUIRED, $label), ManifestException::CODE_MALFORMED);
        }

        $value = $object->{$name};

        if (!is_string($value)) {
            $this->refuse(sprintf(ManifestException::FIELD_TYPE, $label), ManifestException::CODE_MALFORMED);
        }

        if ($value === '') {
            $this->refuse(sprintf(ManifestException::FIELD_EMPTY, $label), ManifestException::CODE_MALFORMED);
        }

        return $value;
    }

    private function objectField(stdClass $object, string $name): stdClass
    {
        if (!property_exists($object, $name)) {
            $this->refuse(sprintf(ManifestException::FIELD_REQUIRED, $name), ManifestException::CODE_MALFORMED);
        }

        $value = $object->{$name};

        if (!$value instanceof stdClass) {
            $this->refuse(sprintf(ManifestException::FIELD_TYPE, $name), ManifestException::CODE_MALFORMED);
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    /**
     * A list that a manifest need not declare at all.
     *
     * Most modules depend on no other module, and making them write an empty list to say
     * so would refuse every manifest written before dependencies existed. A declared list
     * is judged exactly like a required one.
     *
     * @return list<string>
     */
    private function optionalListField(stdClass $object, string $name, string $label): array
    {
        return property_exists($object, $name) ? $this->listField($object, $name, $label) : [];
    }

    /**
     * @return list<string>
     */
    private function listField(stdClass $object, string $name, ?string $label = null): array
    {
        $label ??= $name;

        if (!property_exists($object, $name)) {
            $this->refuse(sprintf(ManifestException::FIELD_REQUIRED, $label), ManifestException::CODE_MALFORMED);
        }

        $value = $object->{$name};

        if (!is_array($value)) {
            $this->refuse(sprintf(ManifestException::FIELD_TYPE, $label), ManifestException::CODE_MALFORMED);
        }

        $items = [];

        foreach ($value as $item) {
            if (!is_string($item)) {
                $this->refuse(sprintf(ManifestException::FIELD_TYPE, $label), ManifestException::CODE_MALFORMED);
            }

            if ($item === '') {
                $this->refuse(sprintf(ManifestException::FIELD_EMPTY, $label), ManifestException::CODE_MALFORMED);
            }

            $items[] = $item;
        }

        return $items;
    }

    /**
     * The meta keys a module declares it owns, as the declarations the boot will register.
     *
     * An absent list means the module owns no meta key, so a manifest written before meta
     * existed is still accepted. Each entry is read here so a wrong shape is one refusal
     * that names the field, rather than a later fault in the boot.
     *
     * @return list<MetaKeyDeclaration>
     */
    private function metaField(stdClass $owns): array
    {
        if (!property_exists($owns, 'meta')) {
            return [];
        }

        $value = $owns->meta;

        if (!is_array($value)) {
            $this->refuse(sprintf(ManifestException::FIELD_TYPE, 'owns.meta'), ManifestException::CODE_MALFORMED);
        }

        $meta = [];

        foreach ($value as $item) {
            if (!$item instanceof stdClass) {
                $this->refuse(sprintf(ManifestException::FIELD_TYPE, 'owns.meta'), ManifestException::CODE_MALFORMED);
            }

            // A member nobody declared is refused here as it is everywhere else in the
            // manifest: a typo in a key's declaration must not be read as a key with a
            // default, which is what silently ignoring it would do.
            $this->rejectUnknown($item, ['key', 'object_type', 'single', 'schema'], 'owns.meta');

            $meta[] = new MetaKeyDeclaration(
                $this->metaString($item, 'key'),
                $this->metaObjectType($item),
                $this->metaSingle($item),
                $this->metaSchema($item),
            );
        }

        return $meta;
    }

    /**
     * A required, non-empty string member of one meta declaration.
     */
    private function metaString(stdClass $item, string $name): string
    {
        if (!property_exists($item, $name)) {
            $this->refuse(
                sprintf(ManifestException::FIELD_REQUIRED, 'owns.meta.' . $name),
                ManifestException::CODE_MALFORMED,
            );
        }

        $value = $item->{$name};

        if (!is_string($value)) {
            $this->refuse(
                sprintf(ManifestException::FIELD_TYPE, 'owns.meta.' . $name),
                ManifestException::CODE_MALFORMED,
            );
        }

        if ($value === '') {
            $this->refuse(
                sprintf(ManifestException::FIELD_EMPTY, 'owns.meta.' . $name),
                ManifestException::CODE_MALFORMED,
            );
        }

        return $value;
    }

    /**
     * The object type a declared key belongs to, which must be one of the four the meta
     * capabilities speak. Anything else would register a key no capability can reach.
     */
    private function metaObjectType(stdClass $item): string
    {
        $objectType = $this->metaString($item, 'object_type');

        if (!in_array($objectType, MetaCapabilities::OBJECT_TYPES, true)) {
            $this->refuse(
                sprintf(ManifestException::FIELD_INVALID, 'owns.meta.object_type'),
                ManifestException::CODE_MALFORMED,
            );
        }

        return $objectType;
    }

    /**
     * Whether the key is single-value, which the declaration states as a boolean.
     */
    private function metaSingle(stdClass $item): bool
    {
        if (!property_exists($item, 'single')) {
            $this->refuse(
                sprintf(ManifestException::FIELD_REQUIRED, 'owns.meta.single'),
                ManifestException::CODE_MALFORMED,
            );
        }

        $single = $item->single;

        if (!is_bool($single)) {
            $this->refuse(
                sprintf(ManifestException::FIELD_TYPE, 'owns.meta.single'),
                ManifestException::CODE_MALFORMED,
            );
        }

        return $single;
    }

    /**
     * The JSON Schema the value must satisfy, required to be an object so the validation
     * stage always has a document to compile. A boolean schema would be valid JSON Schema
     * but says nothing about a shape, so it is refused rather than stored unjudged.
     */
    private function metaSchema(stdClass $item): stdClass
    {
        if (!property_exists($item, 'schema')) {
            $this->refuse(
                sprintf(ManifestException::FIELD_REQUIRED, 'owns.meta.schema'),
                ManifestException::CODE_MALFORMED,
            );
        }

        $schema = $item->schema;

        if (!$schema instanceof stdClass) {
            $this->refuse(
                sprintf(ManifestException::FIELD_TYPE, 'owns.meta.schema'),
                ManifestException::CODE_MALFORMED,
            );
        }

        // An object is not yet a schema: a keyword the library refuses would compile
        // here and throw at the first write, with the module long since accepted. The
        // engine that will judge the values says now whether it can. A caller that
        // holds no engine keeps the shape check alone, which is what it had before.
        $refusal = $this->values?->refusalOf($schema, 'declared-meta/manifest');

        if ($refusal !== null) {
            $this->refuse(
                sprintf(ManifestException::SCHEMA_UNUSABLE, 'owns.meta.schema', $refusal),
                ManifestException::CODE_MALFORMED,
            );
        }

        return $schema;
    }

    /**
     * @param list<string> $allowed
     */
    private function rejectUnknown(stdClass $object, array $allowed, string $prefix): void
    {
        foreach (array_keys(get_object_vars($object)) as $name) {
            if (!in_array($name, $allowed, true)) {
                $field = $prefix === '' ? $name : $prefix . '.' . $name;
                $this->refuse(sprintf(ManifestException::FIELD_UNKNOWN, $field), ManifestException::CODE_MALFORMED);
            }
        }
    }

    /**
     * @return list<string>
     */
    /**
     * Every field a manifest may carry, required or not. A field that is optional is
     * still a field, so leaving it out of this list would refuse the manifests that
     * declare it as if they had invented a name.
     *
     * @return list<string>
     */
    private static function declarableFields(): array
    {
        return [...ModuleManifest::FIELDS, ...ModuleManifest::OPTIONAL_FIELDS];
    }

    /**
     * @return list<string>
     */
    private function rootNames(): array
    {
        $names = [];

        foreach (self::declarableFields() as $field) {
            $names[] = explode('.', $field, 2)[0];
        }

        return array_values(array_unique($names));
    }

    /**
     * @return list<string>
     */
    private function childNames(string $parent): array
    {
        $names = [];
        $prefix = $parent . '.';

        foreach (self::declarableFields() as $field) {
            if (str_starts_with($field, $prefix)) {
                $names[] = substr($field, strlen($prefix));
            }
        }

        return $names;
    }

    private function assertKey(string $key): void
    {
        if (!$this->isModuleKey($key)) {
            $this->refuse(sprintf(ManifestException::FIELD_INVALID, 'key'), ManifestException::CODE_MALFORMED);
        }
    }

    private function assertVersion(string $version): void
    {
        try {
            SemVer::parse($version);
        } catch (InvalidArgumentException $exception) {
            $this->refuse(
                sprintf(ManifestException::FIELD_INVALID, 'version'),
                ManifestException::CODE_MALFORMED,
                $exception,
            );
        }
    }

    private function parseRange(string $range, string $field): VersionRange
    {
        try {
            return VersionRange::parse($range);
        } catch (InvalidArgumentException $exception) {
            $this->refuse(
                sprintf(ManifestException::FIELD_INVALID, $field),
                ManifestException::CODE_MALFORMED,
                $exception,
            );
        }
    }

    /**
     * A dependency is named by the key a module registers under, so it has to be shaped like one.
     *
     * @param list<string> $modules
     */
    private function assertModules(array $modules): void
    {
        foreach ($modules as $module) {
            if (!$this->isModuleKey($module)) {
                $this->refuse(
                    sprintf(ManifestException::FIELD_INVALID, 'requires.modules'),
                    ManifestException::CODE_MALFORMED,
                );
            }
        }

        $this->rejectDuplicates($modules, 'requires.modules');
    }

    private function isModuleKey(string $key): bool
    {
        return preg_match('/\A[a-z][a-z0-9]*(?:[._\/-][a-z0-9]+)*\z/', $key) === 1 && $key !== CoreMigrations::OWNER;
    }

    /**
     * @param list<string> $capabilities
     */
    private function assertCapabilities(array $capabilities): void
    {
        foreach ($capabilities as $capability) {
            try {
                CapabilityKey::fromString($capability);
            } catch (InvalidArgumentException $exception) {
                $this->refuse(
                    sprintf(ManifestException::FIELD_INVALID, 'capabilities'),
                    ManifestException::CODE_MALFORMED,
                    $exception,
                );
            }
        }

        $this->rejectDuplicates($capabilities, 'capabilities');
    }

    /**
     * @param list<string> $tables
     */
    private function assertTables(array $tables): void
    {
        foreach ($tables as $table) {
            if (preg_match('/\Ajoos_[a-z][a-z0-9_]*\z/', $table) !== 1) {
                $this->refuse(
                    sprintf(ManifestException::FIELD_INVALID, 'owns.tables'),
                    ManifestException::CODE_MALFORMED,
                );
            }
        }

        $this->rejectDuplicates($tables, 'owns.tables');
    }

    /**
     * @param list<string> $values
     */
    private function rejectDuplicates(array $values, string $field): void
    {
        $seen = [];

        foreach ($values as $value) {
            if (isset($seen[$value])) {
                $this->refuse(
                    sprintf(ManifestException::FIELD_DUPLICATE, $field, $value),
                    ManifestException::CODE_MALFORMED,
                );
            }

            $seen[$value] = true;
        }
    }

    private function assertCore(VersionRange $range, string $declared): void
    {
        if (!$range->satisfiedBy($this->running)) {
            $this->refuse(
                sprintf(ManifestException::CORE_RANGE, $declared, $this->coreVersion),
                ManifestException::CODE_CORE_RANGE,
            );
        }
    }

    /**
     * @param list<string> $capabilities
     */
    private function assertCapabilityClaims(array $capabilities, string $asking): void
    {
        foreach ($capabilities as $capability) {
            $recorded = $this->claims->capabilityOwner($capability);
            $registered = $this->isRegistered($capability);
            // A key the registry returns with no module beside it was registered by Core.
            $holder = $recorded ?? ($registered ? CoreMigrations::OWNER : null);

            if ($holder === null) {
                continue;
            }

            $this->refuse(
                sprintf(ManifestException::CAPABILITY_COLLISION, $capability, $holder, $asking),
                ManifestException::CODE_CAPABILITY_COLLISION,
            );
        }
    }

    /**
     * The intervals this manifest declares, or none when it declares no `owns.schedules`.
     *
     * Each entry is an object with a name, the seconds between runs and the display
     * name WordPress shows. The value object decides what a name and a length may be,
     * so the floor and the naming rule are stated once; a refusal here only translates
     * that answer into the manifest's own vocabulary.
     *
     * @return list<ScheduleInterval>
     */
    private function scheduleField(stdClass $owns): array
    {
        if (!property_exists($owns, 'schedules')) {
            return [];
        }

        $value = $owns->schedules;

        if (!is_array($value)) {
            $this->refuse(
                sprintf(ManifestException::FIELD_TYPE, 'owns.schedules'),
                ManifestException::CODE_MALFORMED,
            );
        }

        $schedules = [];
        $names = [];

        foreach ($value as $entry) {
            $schedule = $this->schedule($entry);
            $schedules[] = $schedule;
            $names[] = $schedule->name;
        }

        $this->rejectDuplicates($names, 'owns.schedules');

        return $schedules;
    }

    /**
     * One declared interval, read from the manifest.
     */
    private function schedule(mixed $entry): ScheduleInterval
    {
        if (!$entry instanceof stdClass) {
            $this->refuse(
                sprintf(ManifestException::FIELD_TYPE, 'owns.schedules'),
                ManifestException::CODE_MALFORMED,
            );
        }

        $this->rejectUnknown($entry, ['name', 'interval', 'display'], 'owns.schedules');
        $name = $this->stringField($entry, 'name', 'owns.schedules.name');
        $display = $this->stringField($entry, 'display', 'owns.schedules.display');

        if (!property_exists($entry, 'interval')) {
            $this->refuse(
                sprintf(ManifestException::FIELD_REQUIRED, 'owns.schedules.interval'),
                ManifestException::CODE_MALFORMED,
            );
        }

        if (!is_int($entry->interval)) {
            $this->refuse(
                sprintf(ManifestException::FIELD_TYPE, 'owns.schedules.interval'),
                ManifestException::CODE_MALFORMED,
            );
        }

        try {
            return new ScheduleInterval($name, $entry->interval, $display);
        } catch (InvalidArgumentException $exception) {
            // The value object's own sentence names the floor and the reason for it,
            // which is what the acceptance criterion asks the refusal to say.
            $this->refuse($exception->getMessage(), ManifestException::CODE_MALFORMED, $exception);
        }
    }

    /**
     * @param list<ScheduleInterval> $schedules
     */
    private function assertScheduleClaims(array $schedules, string $asking): void
    {
        foreach ($schedules as $schedule) {
            $holder = $this->claims->scheduleOwner($schedule->name);

            if ($holder === null) {
                continue;
            }

            $this->refuse(
                sprintf(ManifestException::SCHEDULE_COLLISION, $schedule->name, $holder, $asking),
                ManifestException::CODE_SCHEDULE_COLLISION,
            );
        }
    }

    /**
     * @param list<string> $tables
     */
    private function assertTableClaims(array $tables, string $asking): void
    {
        foreach ($tables as $table) {
            $holder = $this->claims->tableOwner($table);

            if ($holder === null) {
                continue;
            }

            $this->refuse(
                sprintf(ManifestException::TABLE_COLLISION, $table, $holder, $asking),
                ManifestException::CODE_TABLE_COLLISION,
            );
        }
    }

    /**
     * A meta key listed twice for the same object type in one manifest is malformed, the
     * same way a table or capability listed twice is.
     *
     * @param list<MetaKeyDeclaration> $meta
     */
    private function assertMeta(array $meta): void
    {
        $seen = [];

        foreach ($meta as $declaration) {
            $target = $declaration->objectType . ':' . $declaration->key;

            if (isset($seen[$target])) {
                $this->refuse(
                    sprintf(ManifestException::FIELD_DUPLICATE, 'owns.meta', $target),
                    ManifestException::CODE_MALFORMED,
                );
            }

            $seen[$target] = true;
        }
    }

    /**
     * @param list<MetaKeyDeclaration> $meta
     */
    private function assertMetaClaims(array $meta, string $asking): void
    {
        foreach ($meta as $declaration) {
            $holder = $this->claims->metaOwner($declaration->objectType, $declaration->key);

            if ($holder === null) {
                continue;
            }

            $this->refuse(
                sprintf(
                    ManifestException::META_COLLISION,
                    $declaration->key,
                    $declaration->objectType,
                    $holder,
                    $asking,
                ),
                ManifestException::CODE_META_COLLISION,
            );
        }
    }

    private function isRegistered(string $capability): bool
    {
        try {
            $this->registry->resolve(CapabilityKey::fromString($capability));
        } catch (UnknownCapabilityException) {
            return false;
        }

        return true;
    }

    private function refuse(string $message, string $code, ?Throwable $previous = null): never
    {
        throw new ManifestException($message, $code, $previous);
    }
}
