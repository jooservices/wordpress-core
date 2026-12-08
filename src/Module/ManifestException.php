<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use RuntimeException;
use Throwable;

/**
 * A manifest was refused. The message is the contract: it names the range, both
 * owners, or the field. The code is stable and is not an HTTP catalogue entry.
 */
final class ManifestException extends RuntimeException
{
    public const CODE_CORE_RANGE = 'joos.module.core_range';

    public const CODE_CAPABILITY_COLLISION = 'joos.module.capability_collision';

    public const CODE_TABLE_COLLISION = 'joos.module.table_collision';

    public const CODE_META_COLLISION = 'joos.module.meta_collision';

    public const CODE_SCHEDULE_COLLISION = 'joos.module.schedule_collision';

    public const CODE_MALFORMED = 'joos.module.malformed';

    public const CORE_RANGE = 'Core range "%s" does not match the running Core %s.';

    public const CAPABILITY_COLLISION = 'Capability "%s" is already owned by "%s"; "%s" cannot claim it.';

    public const TABLE_COLLISION = 'Table "%s" is already owned by "%s"; "%s" cannot claim it.';

    public const META_COLLISION = 'Meta key "%s" for "%s" is already owned by "%s"; "%s" cannot claim it.';

    public const SCHEDULE_COLLISION = 'Schedule "%s" is already owned by "%s"; "%s" cannot claim it.';

    public const FIELD_REQUIRED = 'Manifest field "%s" is required.';

    public const FIELD_TYPE = 'Manifest field "%s" has the wrong type.';

    public const FIELD_EMPTY = 'Manifest field "%s" is empty.';

    public const FIELD_UNKNOWN = 'Manifest field "%s" is not a manifest field.';

    public const FIELD_INVALID = 'Manifest field "%s" is not valid.';

    public const FIELD_DUPLICATE = 'Manifest field "%s" lists "%s" more than once.';

    public const NOT_JSON = 'Manifest field "manifest" is not valid JSON.';

    public const UNREADABLE = 'Manifest field "manifest" could not be read from "%s".';

    public const RUNNING_CORE = 'Running Core version "%s" is not a stable version.';

    public const SCHEMA_UNUSABLE = 'Manifest field "%s" is not a schema the validator can use: %s';

    /** @var array<string, array{string, string}> */
    public const REFUSALS = [
        'core range' => [self::CODE_CORE_RANGE, self::CORE_RANGE],
        'capability collision' => [self::CODE_CAPABILITY_COLLISION, self::CAPABILITY_COLLISION],
        'table collision' => [self::CODE_TABLE_COLLISION, self::TABLE_COLLISION],
        'meta collision' => [self::CODE_META_COLLISION, self::META_COLLISION],
        'schedule collision' => [self::CODE_SCHEDULE_COLLISION, self::SCHEDULE_COLLISION],
        'required field' => [self::CODE_MALFORMED, self::FIELD_REQUIRED],
        'wrong type' => [self::CODE_MALFORMED, self::FIELD_TYPE],
        'empty field' => [self::CODE_MALFORMED, self::FIELD_EMPTY],
        'unknown field' => [self::CODE_MALFORMED, self::FIELD_UNKNOWN],
        'invalid field' => [self::CODE_MALFORMED, self::FIELD_INVALID],
        'duplicate value' => [self::CODE_MALFORMED, self::FIELD_DUPLICATE],
        'not json' => [self::CODE_MALFORMED, self::NOT_JSON],
        'unreadable manifest' => [self::CODE_MALFORMED, self::UNREADABLE],
        'running core' => [self::CODE_MALFORMED, self::RUNNING_CORE],
        'unusable schema' => [self::CODE_MALFORMED, self::SCHEMA_UNUSABLE],
    ];

    public function __construct(string $message, private string $errorCode, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
