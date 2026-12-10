<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

use JOOservices\Core\Audit\AuditLog;
use JOOservices\Core\Audit\AuditListHandler;
use JOOservices\Core\Audit\PersistentAuditStage;
use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Cache\CacheDeleteHandler;
use JOOservices\Core\Cache\CacheFlushHandler;
use JOOservices\Core\Cache\FlushSwitch;
use JOOservices\Core\Cache\CacheGetHandler;
use JOOservices\Core\Cache\CacheSetHandler;
use JOOservices\Core\Cache\ExposedCacheGroups;
use JOOservices\Core\Capability\Pagination\CursorSigner;
use JOOservices\Core\Capability\Etag\ConditionalExecution;
use JOOservices\Core\Capability\Idempotency\IdempotencyWindow;
use JOOservices\Core\Capability\Idempotency\IdempotentExecution;
use JOOservices\Core\Capability\Etag\ConditionalStateReader;
use JOOservices\Core\Capability\Etag\ConditionalStateReaders;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Capability\RateLimit\RateLimitCounter;
use JOOservices\Core\Capability\RateLimit\RateLimitedExecution;
use JOOservices\Core\Capability\Pipeline\ActorAuthentication;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Capability\Pipeline\AuditStage;
use JOOservices\Core\Capability\Pipeline\AuthenticationStage;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Pipeline\CapabilityExecution;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\FieldPolicyExecution;
use JOOservices\Core\Capability\Pipeline\PolicyEnforcement;
use JOOservices\Core\Capability\Pipeline\PolicyStage;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Capability\Pipeline\SchemaValidation;
use JOOservices\Core\Capability\Pipeline\ValidationStage;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Clock\Clock;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use JOOservices\Core\Identity\ActorResolver;
use JOOservices\Core\Identity\PolicyAuthority;
use JOOservices\Core\Kernel\KernelBootRegistrar;
use JOOservices\Core\Meta\MetaDeleteHandler;
use JOOservices\Core\Meta\MetaGetHandler;
use JOOservices\Core\Meta\MetaKeyPolicy;
use JOOservices\Core\Meta\MetaKeyRegistrar;
use JOOservices\Core\Meta\MetaKeySchemas;
use JOOservices\Core\Meta\MetaListHandler;
use JOOservices\Core\Meta\MetaReader;
use JOOservices\Core\Meta\MetaSetHandler;
use JOOservices\Core\Meta\MetaWriter;
use JOOservices\Core\Persistence\Cache\CachePort;
use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\Repository\AuditRepository;
use JOOservices\Core\Persistence\Repository\IdempotencyRepository;
use JOOservices\Core\Persistence\Repository\JobRepository;
use JOOservices\Core\Modules\ModuleListHandler;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use JOOservices\Core\Identity\RequestEnvironment;
use JOOservices\Core\Identity\TokenAuthenticator;
use JOOservices\Core\Identity\TokenIdentity;
use JOOservices\Core\Persistence\Repository\TokenRepository;
use JOOservices\Core\Tokens\TokenIssueHandler;
use JOOservices\Core\Tokens\TokenListHandler;
use JOOservices\Core\Tokens\TokenRevokeHandler;
use JOOservices\Core\Roles\Capabilities;
use JOOservices\Core\Roles\CapabilityChangeHandler;
use JOOservices\Core\Roles\CapabilityEffectiveHandler;
use JOOservices\Core\Roles\EffectiveCapabilitiesCache;
use JOOservices\Core\Roles\RoleCreateHandler;
use JOOservices\Core\Roles\RoleDeleteHandler;
use JOOservices\Core\Roles\RoleGetHandler;
use JOOservices\Core\Roles\RoleUpdateHandler;
use JOOservices\Core\Roles\Roles;
use JOOservices\Core\Schedule\DeclaredIntervals;
use JOOservices\Core\Schedule\ScheduleCreateHandler;
use JOOservices\Core\Schedule\ScheduleDeleteHandler;
use JOOservices\Core\Schedule\ScheduleGetHandler;
use JOOservices\Core\Schedule\ScheduleListHandler;
use JOOservices\Core\Schedule\ScheduleUpdateHandler;
use JOOservices\Core\Schedule\ScheduledEvents;
use JOOservices\Core\Settings\ExposedSettings;
use JOOservices\Core\Settings\SettingsDeleteHandler;
use JOOservices\Core\Settings\SettingsConditionalStateReader;
use JOOservices\Core\Settings\SettingsGetHandler;
use JOOservices\Core\Registry\CapabilityListHandler;
use JOOservices\Core\Registry\ContractDescription;
use JOOservices\Core\Settings\SettingsListHandler;
use JOOservices\Core\Settings\SettingsReader;
use JOOservices\Core\Settings\SettingsSetHandler;
use JOOservices\Core\Settings\SettingsWriter;
use JOOservices\Core\Status\ContainerState;
use JOOservices\Core\Status\StatusGetHandler;
use JOOservices\Core\Status\StatusReader;
use JOOservices\Core\Transients\ExposedTransients;
use JOOservices\Core\Transients\TransientDeleteHandler;
use JOOservices\Core\Transients\TransientGetHandler;
use JOOservices\Core\Transients\TransientReader;
use JOOservices\Core\Transients\TransientSetHandler;
use JOOservices\Core\Transients\TransientWriter;

/**
 * The service definitions used by both the build compiler and runtime fallback.
 */
final class CoreServiceGraph
{
    private const SCHEMA_BASE_URI = 'https://schemas.jooservices.com/core/';

    /**
     * The settings Core answers for through settings.get@v1.
     *
     * They are the site's own description and formatting, which WordPress already
     * shows to any visitor; nothing here reveals more than the rendered page does.
     * A key outside this list is refused, so an option another plugin stores a secret
     * in can never be read through Core.
     *
     * @var list<string>
     */
    private const EXPOSED_SETTINGS = [
        'blogname',
        'blogdescription',
        'timezone_string',
        'date_format',
        'time_format',
        'start_of_week',
    ];

    /**
     * The transient keys Core answers for through transient.get@v1.
     *
     * They are the update-check caches WordPress itself keeps: an integration that
     * wants to see whether updates are pending reads one of these, and one that wants
     * WordPress to check again clears it. A key outside this list is refused, so a
     * transient another plugin caches its own data in can never be read through Core.
     *
     * @var list<string>
     */
    private const EXPOSED_TRANSIENTS = [
        'update_core',
        'update_plugins',
        'update_themes',
    ];

    /**
     * The cache groups Core answers for through cache.get@v1 and friends.
     *
     * They are Core's own groups, the ones an operator may need to inspect or correct
     * when an entry has gone stale. A group another plugin uses for its internals is
     * refused, so a caller cannot read those through Core.
     *
     * No group that answers for a credential belongs on this list. Core keeps its tokens
     * out of the cache altogether, so there is nothing to read there today; naming the
     * token table's group here later would let a caller read a credential record by the
     * hash of the token and write a forged one the next authentication would believe.
     *
     * @var list<string>
     */
    private const EXPOSED_CACHE_GROUPS = [
        'joos_module_state',
        'joos_idempotency',
    ];

    /**
     * @return array{services: list<ServiceDefinition>, aliases: list<AliasDefinition>}
     */
    public static function definitions(): array
    {
        return [
            'services' => [
                new ServiceDefinition(CapabilityRegistry::class, CapabilityRegistry::class),
                new ServiceDefinition(
                    SchemaLoader::class,
                    SchemaLoader::class,
                    [],
                    [self::class, 'schemaLoader'],
                ),
                new ServiceDefinition(
                    SchemaValidator::class,
                    SchemaValidator::class,
                    [new ServiceReference(SchemaLoader::class)],
                ),
                new ServiceDefinition(
                    IdempotencyWindow::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Idempotency\\SiteIdempotencyWindow',
                ),
                new ServiceDefinition(
                    RequestEnvironment::class,
                    RequestEnvironment::class,
                    [],
                    [self::class, 'requestEnvironment'],
                ),
                new ServiceDefinition(
                    ActorResolver::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Identity\\WordPressActorResolver',
                    [
                        new ServiceReference(RequestEnvironment::class),
                        new ServiceReference(TokenIdentity::class),
                    ],
                ),
                new ServiceDefinition(
                    PolicyAuthority::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Identity\\WordPressPolicyAuthority',
                ),
                new ServiceDefinition(ResolvedActors::class, ResolvedActors::class),
                new ServiceDefinition(CallerUnderWay::class, CallerUnderWay::class),
                new ServiceDefinition(
                    AuthenticationStage::class,
                    ActorAuthentication::class,
                    [
                        new ServiceReference(ActorResolver::class),
                        new ServiceReference(ResolvedActors::class),
                        new ServiceReference(CallerUnderWay::class),
                    ],
                ),
                new ServiceDefinition(
                    ValidationStage::class,
                    SchemaValidation::class,
                    [
                        new ServiceReference(SchemaLoader::class),
                        new ServiceReference(SchemaValidator::class),
                        new ServiceReference(MetaKeySchemas::class),
                    ],
                ),
                new ServiceDefinition(
                    PolicyStage::class,
                    PolicyEnforcement::class,
                    [new ServiceReference(ResolvedActors::class), new ServiceReference(PolicyAuthority::class)],
                ),
                new ServiceDefinition(
                    CapabilityExecution::class,
                    CapabilityExecution::class,
                    [
                        new ServiceReference(CapabilityRegistry::class),
                        new ServiceReference(SchemaLoader::class),
                        new ServiceReference(SchemaValidator::class),
                    ],
                ),
                new ServiceDefinition(
                    CursorSigner::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Pagination\\WordPressCursorSigner',
                ),
                // Idempotency sits between the field policy and the handler: what it
                // records is the handler's own answer, so a replay is filtered by the
                // rights of the caller being served now. A record of the filtered answer
                // would hand back a field the caller may since have lost.
                new ServiceDefinition(
                    IdempotentExecution::class,
                    IdempotentExecution::class,
                    [
                        new ServiceReference(CapabilityExecution::class),
                        new ServiceReference(IdempotencyRepository::class),
                        new ServiceReference(CallerUnderWay::class),
                        new ServiceReference(IdempotencyWindow::class),
                    ],
                ),
                new ServiceDefinition(
                    FieldPolicyExecution::class,
                    FieldPolicyExecution::class,
                    [
                        new ServiceReference(IdempotentExecution::class),
                        new ServiceReference(ResolvedActors::class),
                        new ServiceReference(PolicyAuthority::class),
                    ],
                ),
                // Paging wraps the execution, so a list capability is given a position
                // and answers rows, and nothing below it knows a cursor exists.
                new ServiceDefinition(
                    PagedExecution::class,
                    PagedExecution::class,
                    [
                        new ServiceReference(FieldPolicyExecution::class),
                        new ServiceReference(CursorSigner::class),
                    ],
                ),
                // The current represented state a write would overwrite, in the shape the
                // matching read answers, so the ETag a read reported and the ETag a write
                // compares are the same value.
                new ServiceDefinition(
                    ConditionalStateReader::class,
                    SettingsConditionalStateReader::class,
                    [
                        new ServiceReference(SettingsReader::class),
                        new ServiceReference(Redactor::class),
                    ],
                ),
                // A reader belongs to the capability whose state it reads. One reader for
                // every capability would judge a write in one area against another area's
                // state, which refuses a correct write and accepts a stale one; a
                // capability absent from this map is one whose preconditions Core cannot
                // evaluate, and an If-Match sent to it is refused rather than passed over.
                new ServiceDefinition(
                    ConditionalStateReaders::class,
                    ConditionalStateReaders::class,
                    [
                        [
                            'settings.set@v1' => new ServiceReference(ConditionalStateReader::class),
                            'settings.delete@v1' => new ServiceReference(ConditionalStateReader::class),
                        ],
                    ],
                ),
                // Conditions wrap the paging, so a read's ETag is derived from the final
                // body and a guarded write is judged before it reaches the handler.
                new ServiceDefinition(
                    ConditionalExecution::class,
                    ConditionalExecution::class,
                    [
                        new ServiceReference(PagedExecution::class),
                        new ServiceReference(ConditionalStateReaders::class),
                    ],
                ),
                new ServiceDefinition(
                    RateLimitCounter::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\RateLimit\\TransientRateLimitCounter',
                    [
                        new ServiceReference(TransientReader::class),
                        new ServiceReference(TransientWriter::class),
                    ],
                ),
                // The limit is the outermost of them: a call over it reaches neither the
                // operation nor anything the inner stages would record on its behalf.
                new ServiceDefinition(
                    ExecutionStage::class,
                    RateLimitedExecution::class,
                    [
                        new ServiceReference(ConditionalExecution::class),
                        new ServiceReference(RateLimitCounter::class),
                        new ServiceReference(CallerUnderWay::class),
                    ],
                ),
                new ServiceDefinition(Redactor::class, Redactor::class),
                new ServiceDefinition(
                    AuditLog::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Audit\\WordPressAuditLog',
                ),
                new ServiceDefinition(
                    AuditStage::class,
                    PersistentAuditStage::class,
                    [
                        new ServiceReference(AuditRepository::class),
                        new ServiceReference(ResolvedActors::class),
                        new ServiceReference(Redactor::class),
                        new ServiceReference(AuditLog::class),
                    ],
                ),
                new ServiceDefinition(
                    CapabilityDispatcher::class,
                    CapabilityDispatcher::class,
                    [
                        new ServiceReference(CapabilityRegistry::class),
                        new ServiceReference(AuthenticationStage::class),
                        new ServiceReference(ValidationStage::class),
                        new ServiceReference(PolicyStage::class),
                        new ServiceReference(ExecutionStage::class),
                        new ServiceReference(AuditStage::class),
                    ],
                ),
                new ServiceDefinition(
                    ExposedSettings::class,
                    ExposedSettings::class,
                    [self::EXPOSED_SETTINGS],
                ),
                new ServiceDefinition(
                    SettingsReader::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Settings\\WordPressSettingsReader',
                ),
                new ServiceDefinition(
                    SettingsWriter::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Settings\\WordPressSettingsWriter',
                ),
                new ServiceDefinition(
                    SettingsGetHandler::class,
                    SettingsGetHandler::class,
                    [
                        new ServiceReference(ExposedSettings::class),
                        new ServiceReference(SettingsReader::class),
                        new ServiceReference(Redactor::class),
                    ],
                ),
                new ServiceDefinition(
                    SettingsSetHandler::class,
                    SettingsSetHandler::class,
                    [
                        new ServiceReference(ExposedSettings::class),
                        new ServiceReference(SettingsWriter::class),
                        new ServiceReference(Redactor::class),
                    ],
                ),
                new ServiceDefinition(
                    ModuleListHandler::class,
                    ModuleListHandler::class,
                    [new ServiceReference(ModuleStateRepository::class)],
                ),
                new ServiceDefinition(
                    ContainerState::class,
                    'JOOservices\\Core\\Status\\KernelContainerState',
                ),
                new ServiceDefinition(
                    StatusReader::class,
                    StatusReader::class,
                    [],
                    // The adapter builds it, because three of its five parts are facts
                    // only a site holds: its plugin header, its runtime versions and
                    // the database WordPress opened. The same factory serves
                    // wp joos core doctor, so neither surface reads its own copy.
                    ['JOOservices\\Core\\Adapter\\WordPress\\Cli\\SiteSchema', 'status'],
                ),
                new ServiceDefinition(
                    StatusGetHandler::class,
                    StatusGetHandler::class,
                    [new ServiceReference(StatusReader::class)],
                ),
                new ServiceDefinition(
                    ContractDescription::class,
                    ContractDescription::class,
                    [new ServiceReference(SchemaLoader::class)],
                ),
                new ServiceDefinition(
                    CapabilityListHandler::class,
                    CapabilityListHandler::class,
                    [
                        new ServiceReference(CapabilityRegistry::class),
                        new ServiceReference(ContractDescription::class),
                    ],
                ),
                new ServiceDefinition(
                    SettingsListHandler::class,
                    SettingsListHandler::class,
                    [
                        new ServiceReference(ExposedSettings::class),
                        new ServiceReference(SettingsReader::class),
                        new ServiceReference(Redactor::class),
                    ],
                ),
                new ServiceDefinition(
                    SettingsDeleteHandler::class,
                    SettingsDeleteHandler::class,
                    [
                        new ServiceReference(ExposedSettings::class),
                        new ServiceReference(SettingsWriter::class),
                    ],
                ),
                new ServiceDefinition(
                    ExposedTransients::class,
                    ExposedTransients::class,
                    [self::EXPOSED_TRANSIENTS],
                ),
                new ServiceDefinition(
                    TransientReader::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Transients\\WordPressTransientReader',
                ),
                new ServiceDefinition(
                    TransientWriter::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Transients\\WordPressTransientWriter',
                ),
                new ServiceDefinition(
                    TransientGetHandler::class,
                    TransientGetHandler::class,
                    [
                        new ServiceReference(ExposedTransients::class),
                        new ServiceReference(TransientReader::class),
                    ],
                ),
                new ServiceDefinition(
                    TransientSetHandler::class,
                    TransientSetHandler::class,
                    [
                        new ServiceReference(ExposedTransients::class),
                        new ServiceReference(TransientWriter::class),
                    ],
                ),
                new ServiceDefinition(
                    TransientDeleteHandler::class,
                    TransientDeleteHandler::class,
                    [
                        new ServiceReference(ExposedTransients::class),
                        new ServiceReference(TransientWriter::class),
                    ],
                ),
                new ServiceDefinition(Clock::class, 'JOOservices\\Core\\Adapter\\WordPress\\Schedule\\SystemClock'),
                // One registry for the site: the modules fill it while they boot and
                // WordPress reads it when it builds its list of schedules.
                new ServiceDefinition(DeclaredIntervals::class, DeclaredIntervals::class),
                new ServiceDefinition(
                    ScheduledEvents::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Schedule\\WordPressScheduledEvents',
                ),
                new ServiceDefinition(
                    ScheduleListHandler::class,
                    ScheduleListHandler::class,
                    [new ServiceReference(ScheduledEvents::class), new ServiceReference(Clock::class)],
                ),
                new ServiceDefinition(
                    ScheduleGetHandler::class,
                    ScheduleGetHandler::class,
                    [new ServiceReference(ScheduledEvents::class), new ServiceReference(Clock::class)],
                ),
                new ServiceDefinition(
                    ScheduleCreateHandler::class,
                    ScheduleCreateHandler::class,
                    [new ServiceReference(ScheduledEvents::class), new ServiceReference(Clock::class)],
                ),
                new ServiceDefinition(
                    ScheduleUpdateHandler::class,
                    ScheduleUpdateHandler::class,
                    [new ServiceReference(ScheduledEvents::class), new ServiceReference(Clock::class)],
                ),
                new ServiceDefinition(
                    ScheduleDeleteHandler::class,
                    ScheduleDeleteHandler::class,
                    [new ServiceReference(ScheduledEvents::class)],
                ),
                new ServiceDefinition(
                    Roles::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Roles\\WordPressRoles',
                ),
                new ServiceDefinition(
                    RoleCreateHandler::class,
                    RoleCreateHandler::class,
                    [new ServiceReference(Roles::class)],
                ),
                new ServiceDefinition(
                    RoleGetHandler::class,
                    RoleGetHandler::class,
                    [new ServiceReference(Roles::class)],
                ),
                new ServiceDefinition(
                    RoleUpdateHandler::class,
                    RoleUpdateHandler::class,
                    [new ServiceReference(Roles::class), new ServiceReference(EffectiveCapabilitiesCache::class)],
                ),
                new ServiceDefinition(
                    RoleDeleteHandler::class,
                    RoleDeleteHandler::class,
                    [new ServiceReference(Roles::class), new ServiceReference(EffectiveCapabilitiesCache::class)],
                ),
                new ServiceDefinition(
                    Capabilities::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Roles\\WordPressCapabilities',
                ),
                new ServiceDefinition(
                    EffectiveCapabilitiesCache::class,
                    EffectiveCapabilitiesCache::class,
                    [new ServiceReference(CachePort::class)],
                ),
                new ServiceDefinition(
                    CapabilityEffectiveHandler::class,
                    CapabilityEffectiveHandler::class,
                    [
                        new ServiceReference(Capabilities::class),
                        new ServiceReference(EffectiveCapabilitiesCache::class),
                        new ServiceReference(CallerUnderWay::class),
                        new ServiceReference(PolicyAuthority::class),
                    ],
                ),
                self::capabilityChange(CapabilityChangeHandler::GRANT),
                self::capabilityChange(CapabilityChangeHandler::REVOKE),
                new ServiceDefinition(MetaKeySchemas::class, MetaKeySchemas::class),
                new ServiceDefinition(
                    MetaKeyRegistrar::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Meta\\WordPressMetaKeyRegistrar',
                ),
                new ServiceDefinition(
                    MetaReader::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Meta\\WordPressMetaReader',
                ),
                new ServiceDefinition(
                    MetaWriter::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Meta\\WordPressMetaWriter',
                    [new ServiceReference(MetaReader::class)],
                ),
                new ServiceDefinition(
                    MetaKeyPolicy::class,
                    MetaKeyPolicy::class,
                    [
                        new ServiceReference(MetaReader::class),
                        new ServiceReference(ActorResolver::class),
                        new ServiceReference(PolicyAuthority::class),
                    ],
                ),
                new ServiceDefinition(
                    MetaGetHandler::class,
                    MetaGetHandler::class,
                    [
                        new ServiceReference(MetaKeyPolicy::class),
                        new ServiceReference(MetaReader::class),
                        new ServiceReference(Redactor::class),
                    ],
                ),
                new ServiceDefinition(
                    MetaSetHandler::class,
                    MetaSetHandler::class,
                    [
                        new ServiceReference(MetaKeyPolicy::class),
                        new ServiceReference(MetaWriter::class),
                        new ServiceReference(Redactor::class),
                    ],
                ),
                new ServiceDefinition(
                    MetaListHandler::class,
                    MetaListHandler::class,
                    [new ServiceReference(MetaReader::class)],
                ),
                new ServiceDefinition(
                    MetaDeleteHandler::class,
                    MetaDeleteHandler::class,
                    [
                        new ServiceReference(MetaKeyPolicy::class),
                        new ServiceReference(MetaWriter::class),
                        new ServiceReference(Redactor::class),
                    ],
                ),
                new ServiceDefinition(
                    Database::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Persistence\\WpdbDatabase',
                ),
                new ServiceDefinition(
                    CachePort::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Persistence\\WordPressCachePort',
                ),
                new ServiceDefinition(
                    ExposedCacheGroups::class,
                    ExposedCacheGroups::class,
                    [self::EXPOSED_CACHE_GROUPS],
                ),
                new ServiceDefinition(
                    CacheGetHandler::class,
                    CacheGetHandler::class,
                    [
                        new ServiceReference(ExposedCacheGroups::class),
                        new ServiceReference(CachePort::class),
                        new ServiceReference(Redactor::class),
                    ],
                ),
                new ServiceDefinition(
                    CacheSetHandler::class,
                    CacheSetHandler::class,
                    [
                        new ServiceReference(ExposedCacheGroups::class),
                        new ServiceReference(CachePort::class),
                        new ServiceReference(Redactor::class),
                    ],
                ),
                new ServiceDefinition(
                    CacheDeleteHandler::class,
                    CacheDeleteHandler::class,
                    [
                        new ServiceReference(ExposedCacheGroups::class),
                        new ServiceReference(CachePort::class),
                    ],
                ),
                // The deployment's own answer, read from the site when it is asked, so an
                // operator turns flushing on in wp-config.php rather than in Core.
                new ServiceDefinition(
                    FlushSwitch::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Cache\\WordPressFlushSwitch',
                ),
                new ServiceDefinition(
                    CacheFlushHandler::class,
                    CacheFlushHandler::class,
                    [
                        new ServiceReference(ExposedCacheGroups::class),
                        new ServiceReference(FlushSwitch::class),
                        new ServiceReference(CachePort::class),
                    ],
                ),
                new ServiceDefinition(
                    AuditRepository::class,
                    AuditRepository::class,
                    [new ServiceReference(Database::class)],
                ),
                new ServiceDefinition(
                    AuditListHandler::class,
                    AuditListHandler::class,
                    [new ServiceReference(AuditRepository::class)],
                ),
                new ServiceDefinition(
                    TokenIssueHandler::class,
                    TokenIssueHandler::class,
                    [
                        new ServiceReference(TokenRepository::class),
                        new ServiceReference(CapabilityRegistry::class),
                        new ServiceReference(CallerUnderWay::class),
                    ],
                ),
                new ServiceDefinition(
                    TokenRevokeHandler::class,
                    TokenRevokeHandler::class,
                    [
                        new ServiceReference(TokenRepository::class),
                        new ServiceReference(CallerUnderWay::class),
                    ],
                ),
                new ServiceDefinition(
                    TokenListHandler::class,
                    TokenListHandler::class,
                    [
                        new ServiceReference(TokenRepository::class),
                        new ServiceReference(CallerUnderWay::class),
                        new ServiceReference(PolicyAuthority::class),
                    ],
                ),
                new ServiceDefinition(
                    TokenIdentity::class,
                    TokenAuthenticator::class,
                    [new ServiceReference(TokenRepository::class)],
                ),
                new ServiceDefinition(
                    TokenRepository::class,
                    TokenRepository::class,
                    [new ServiceReference(Database::class)],
                ),
                new ServiceDefinition(
                    IdempotencyRepository::class,
                    IdempotencyRepository::class,
                    [new ServiceReference(Database::class), new ServiceReference(CachePort::class)],
                ),
                new ServiceDefinition(
                    ModuleStateRepository::class,
                    ModuleStateRepository::class,
                    [new ServiceReference(Database::class), new ServiceReference(CachePort::class)],
                ),
                new ServiceDefinition(
                    JobRepository::class,
                    JobRepository::class,
                    [new ServiceReference(Database::class)],
                ),
                new ServiceDefinition(
                    ProblemRenderer::class,
                    ProblemRenderer::class,
                    [new ServiceReference(Redactor::class)],
                ),
                new ServiceDefinition(
                    KernelBootRegistrar::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Admin\\WordPressKernelRegistrar',
                    [
                        new ServiceReference(CapabilityRegistry::class),
                        new ServiceReference(SchemaLoader::class),
                        new ServiceReference(CapabilityDispatcher::class),
                        new ServiceReference(PolicyAuthority::class),
                        new ServiceReference(MetaKeySchemas::class),
                        new ServiceReference(MetaKeyRegistrar::class),
                        new ServiceReference(EffectiveCapabilitiesCache::class),
                    ],
                ),
            ],
            'aliases' => [],
        ];
    }

    /**
     * One of the two capability-change handlers. They differ only in the direction they
     * move a capability, so the service id carries the direction and the handler is told
     * which one it is; the contract's handler reference names the same id.
     */
    private static function capabilityChange(string $change): ServiceDefinition
    {
        return new ServiceDefinition(
            CapabilityChangeHandler::class . '.' . $change,
            CapabilityChangeHandler::class,
            [
                new ServiceReference(Capabilities::class),
                new ServiceReference(CallerUnderWay::class),
                new ServiceReference(PolicyAuthority::class),
                $change,
                new ServiceReference(EffectiveCapabilitiesCache::class),
            ],
        );
    }

    public static function schemaLoader(): SchemaLoader
    {
        return new SchemaLoader(self::SCHEMA_BASE_URI, dirname(__DIR__, 2));
    }

    /**
     * The server variables of the request being served. This is the one place that reads
     * the superglobal, so everything which resolves an identity is given what it needs.
     */
    public static function requestEnvironment(): RequestEnvironment
    {
        $server = [];

        foreach ($_SERVER as $key => $value) {
            if (is_string($key)) {
                $server[$key] = $value;
            }
        }

        return new RequestEnvironment($server);
    }
}
