<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

use JOOservices\Core\Capability\Pipeline\ActorAuthentication;
use JOOservices\Core\Capability\Pipeline\AuditStage;
use JOOservices\Core\Capability\Pipeline\AuthenticationStage;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Pipeline\CapabilityExecution;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\FieldPolicyExecution;
use JOOservices\Core\Capability\Pipeline\PolicyEnforcement;
use JOOservices\Core\Capability\Pipeline\PolicyStage;
use JOOservices\Core\Capability\Pipeline\RecordingAuditStage;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Capability\Pipeline\SchemaValidation;
use JOOservices\Core\Capability\Pipeline\ValidationStage;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use JOOservices\Core\Identity\ActorResolver;
use JOOservices\Core\Identity\PolicyAuthority;
use JOOservices\Core\Kernel\KernelBootRegistrar;

/**
 * The service definitions used by both the build compiler and runtime fallback.
 */
final class CoreServiceGraph
{
    private const SCHEMA_BASE_URI = 'https://schemas.jooservices.com/core/';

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
                    ActorResolver::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Identity\\WordPressActorResolver',
                    [],
                    [self::class, 'currentActorResolver'],
                ),
                new ServiceDefinition(
                    PolicyAuthority::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Identity\\WordPressPolicyAuthority',
                ),
                new ServiceDefinition(ResolvedActors::class, ResolvedActors::class),
                new ServiceDefinition(
                    AuthenticationStage::class,
                    ActorAuthentication::class,
                    [new ServiceReference(ActorResolver::class), new ServiceReference(ResolvedActors::class)],
                ),
                new ServiceDefinition(
                    ValidationStage::class,
                    SchemaValidation::class,
                    [new ServiceReference(SchemaLoader::class), new ServiceReference(SchemaValidator::class)],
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
                    ExecutionStage::class,
                    FieldPolicyExecution::class,
                    [
                        new ServiceReference(CapabilityExecution::class),
                        new ServiceReference(ResolvedActors::class),
                        new ServiceReference(PolicyAuthority::class),
                    ],
                ),
                new ServiceDefinition(
                    AuditStage::class,
                    RecordingAuditStage::class,
                    [new ServiceReference(ResolvedActors::class)],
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
                new ServiceDefinition(ProblemRenderer::class, ProblemRenderer::class),
                new ServiceDefinition(
                    KernelBootRegistrar::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Admin\\WordPressKernelRegistrar',
                    [
                        new ServiceReference(CapabilityRegistry::class),
                        new ServiceReference(SchemaLoader::class),
                        new ServiceReference(CapabilityDispatcher::class),
                        new ServiceReference(PolicyAuthority::class),
                    ],
                ),
            ],
            'aliases' => [],
        ];
    }

    public static function schemaLoader(): SchemaLoader
    {
        return new SchemaLoader(self::SCHEMA_BASE_URI, dirname(__DIR__, 2));
    }

    public static function currentActorResolver(): object
    {
        $server = [];

        foreach ($_SERVER as $key => $value) {
            if (is_string($key)) {
                $server[$key] = $value;
            }
        }

        $resolverClass = 'JOOservices\\Core\\Adapter\\WordPress\\Identity\\WordPressActorResolver';
        return new $resolverClass($server);
    }
}
