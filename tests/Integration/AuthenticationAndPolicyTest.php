<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * JOOWP-92 on a real WordPress: a real administrator, a real subscriber and a real
 * anonymous request go through the real dispatcher with the real adapters. Each request is
 * its own PHP process, so no user, cookie or nonce carries from one to the next.
 */
final class AuthenticationAndPolicyTest extends TestCase
{
    private const SECRET = 'ADMIN-ONLY-VALUE';

    private const HELPERS = <<<'PHP'
        use JOOservices\Core\Adapter\WordPress\Identity\WordPressActorResolver;
        use JOOservices\Core\Adapter\WordPress\Identity\WordPressPolicyAuthority;
        use JOOservices\Core\Capability\Contract\AbilityExposure;
        use JOOservices\Core\Capability\Contract\CapabilityContract;
        use JOOservices\Core\Capability\Contract\CapabilityHandler;
        use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
        use JOOservices\Core\Capability\Contract\CapabilityKey;
        use JOOservices\Core\Capability\Contract\ExposureFlags;
        use JOOservices\Core\Capability\Contract\FieldPolicy;
        use JOOservices\Core\Capability\Contract\FieldRule;
        use JOOservices\Core\Capability\Contract\IdempotencyRule;
        use JOOservices\Core\Capability\Contract\PolicyRequirement;
        use JOOservices\Core\Capability\Contract\SchemaReference;
        use JOOservices\Core\Capability\Contract\SideEffectClass;
        use JOOservices\Core\Capability\Contract\TransactionMode;
        use JOOservices\Core\Capability\Pipeline\ActorAuthentication;
        use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
        use JOOservices\Core\Capability\Pipeline\AuditStage;
        use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
        use JOOservices\Core\Capability\Pipeline\ExecutionStage;
        use JOOservices\Core\Capability\Pipeline\FieldPolicyExecution;
        use JOOservices\Core\Capability\Pipeline\PipelineContext;
        use JOOservices\Core\Capability\Pipeline\PipelineResponse;
        use JOOservices\Core\Capability\Pipeline\PolicyEnforcement;
        use JOOservices\Core\Capability\Pipeline\ResolvedActors;
        use JOOservices\Core\Capability\Pipeline\ValidationStage;
        use JOOservices\Core\Capability\Registry\CapabilityRegistry;
        use Psr\Container\ContainerInterface;
        use JOOservices\Core\Container\NotFoundException;

        require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';

        // WordPress offers application passwords only over https or on a local site. The
        // adapter honours that, so the disposable site is declared one that offers them.
        add_filter('wp_is_application_passwords_available', '__return_true');

        final class JoosIntegrationHandler implements CapabilityHandler
        {
            public function handle(mixed $input): mixed
            {
                return $input;
            }
        }

        function joos_handler_container(): ContainerInterface
        {
            return new class implements ContainerInterface {
                public function get(string $id): mixed
                {
                    if (!$this->has($id)) {
                        throw NotFoundException::for($id);
                    }

                    return new JoosIntegrationHandler();
                }

                public function has(string $id): bool
                {
                    return $id === 'joos.integration.handler';
                }
            };
        }

        function joos_contract(string $key, string $policy): CapabilityContract
        {
            return new CapabilityContract(
                CapabilityKey::fromString($key),
                new CapabilityHandlerReference('joos.integration.handler'),
                new SchemaReference('profile/input.json'),
                new SchemaReference('profile/output.json'),
                new PolicyRequirement($policy),
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
                new FieldPolicy(
                    new FieldRule('email', new PolicyRequirement('read')),
                    new FieldRule('secret', new PolicyRequirement('manage_options')),
                ),
            );
        }

        /**
         * One request: the server array and cookies the transport would have, the real chain.
         *
         * @return array<string, mixed>
         */
        function joos_dispatch(array $server, string $key): array
        {
            $registry = new CapabilityRegistry();
            $handlers = joos_handler_container();
            $registry->register(joos_contract('profile.get@v1', 'read'), $handlers);
            $registry->register(joos_contract('profile.admin@v1', 'manage_options'), $handlers);
            $registry->register(joos_contract('profile.public@v1', 'public'), $handlers);

            $actors = new ResolvedActors();
            $authority = new WordPressPolicyAuthority();
            $execution = new class implements ExecutionStage {
                public int $runs = 0;

                public function process(PipelineContext $context): ?PipelineResponse
                {
                    ++$this->runs;

                    return PipelineResponse::success([
                        'name' => 'Ada',
                        'email' => 'ada@example.test',
                        'secret' => 'ADMIN-ONLY-VALUE',
                    ]);
                }
            };
            $audit = new class ($actors) implements AuditStage {
                public array $rows = [];

                public function __construct(private ResolvedActors $actors)
                {
                }

                public function record(PipelineContext $context, PipelineResponse $response, int $microseconds): void
                {
                    $actor = $this->actors->actorFor($context);
                    $this->rows[] = [
                        'capability' => $context->capability->key->toString(),
                        'actor' => $actor?->id,
                        'mechanism' => $actor?->mechanism->value,
                        'code' => $response->problemCode,
                    ];
                }
            };
            $validation = new class implements ValidationStage {
                public function process(PipelineContext $context): ?PipelineResponse
                {
                    return null;
                }
            };

            $dispatcher = new CapabilityDispatcher(
                $registry,
                new ActorAuthentication(
                    new WordPressActorResolver(
                        new \JOOservices\Core\Identity\RequestEnvironment($server),
                        new \JOOservices\Core\Identity\TokenAuthenticator(
                            new \JOOservices\Core\Persistence\Repository\TokenRepository(
                                new \JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase($GLOBALS['wpdb']),
                                new \JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort(),
                            ),
                        ),
                    ),
                    $actors,
                    new CallerUnderWay(),
                ),
                $validation,
                new PolicyEnforcement($actors, $authority),
                new FieldPolicyExecution($execution, $actors, $authority),
                $audit,
            );
            $response = $dispatcher->dispatch(CapabilityKey::fromString($key), []);

            return [
                'body' => $response->body,
                'code' => $response->problemCode,
                'encoded' => json_encode($response),
                'runs' => $execution->runs,
                'audit' => $audit->rows,
            ];
        }

        /**
         * The cookie WordPress would have sent after a login, and the REST nonce its page would
         * hold. The process starts without a current user, so the resolver has to find one.
         */
        function joos_cookie_server(int $userId, bool $withNonce, string $nonceOverride = ''): array
        {
            $expiration = time() + 3600;
            $token = WP_Session_Tokens::get_instance($userId)->create($expiration);
            $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($userId, $expiration, 'logged_in', $token);
            wp_set_current_user($userId);
            $nonce = wp_create_nonce('wp_rest');
            wp_set_current_user(0);

            if ($nonceOverride !== '') {
                return ['HTTP_X_WP_NONCE' => $nonceOverride];
            }

            return $withNonce ? ['HTTP_X_WP_NONCE' => $nonce] : [];
        }
        PHP;

    /** @var array{administrator: array{id: int, login: string, password: string}, subscriber: array{id: int, login: string, password: string}} */
    private static array $users;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        $run = bin2hex(random_bytes(4));
        $created = Site::evaluate(
            self::HELPERS . "\n\$run = " . var_export($run, true) . ";\n" . <<<'PHP'
            $out = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $created = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos-' . $run]);
                $out[$role] = ['id' => $id, 'login' => $login, 'password' => $created[0]];
            }
            joos_result($out);
            PHP
        );

        /** @var array{administrator: array{id: int, login: string, password: string}, subscriber: array{id: int, login: string, password: string}} $created */
        self::$users = $created;
    }

    public function testTheThreeActorsGetThreeDifferentAnswersToOneCapability(): void
    {
        $administrator = $this->asAdministratorByApplicationPassword('profile.get@v1');
        $subscriber = $this->asSubscriberByCookie('profile.get@v1');
        $anonymous = $this->anonymously('profile.get@v1');

        self::assertNull($administrator['code']);
        self::assertSame(['name', 'email', 'secret'], array_keys($this->fields($administrator)));
        self::assertNull($subscriber['code']);
        self::assertSame(['name', 'email'], array_keys($this->fields($subscriber)));
        self::assertSame('joos.unauthenticated', $anonymous['code']);
        self::assertNull($anonymous['body']);
        self::assertSame(0, $anonymous['runs']);

        self::assertSame(
            [[
                'capability' => 'profile.get@v1',
                'actor' => self::$users['administrator']['id'],
                'mechanism' => 'application_password',
                'code' => null,
            ]],
            $administrator['audit'],
        );
        self::assertSame(
            [[
                'capability' => 'profile.get@v1',
                'actor' => self::$users['subscriber']['id'],
                'mechanism' => 'cookie',
                'code' => null,
            ]],
            $subscriber['audit'],
        );
        self::assertSame(
            [[
                'capability' => 'profile.get@v1',
                'actor' => 0,
                'mechanism' => 'anonymous',
                'code' => 'joos.unauthenticated',
            ]],
            $anonymous['audit'],
        );
    }

    public function testAnAdministratorByCookieWithANonceSeesEveryField(): void
    {
        $response = $this->request(
            "\$server = joos_cookie_server({$this->id('administrator')}, true);",
            'profile.get@v1',
        );

        self::assertSame(['name', 'email', 'secret'], array_keys($this->fields($response)));
        self::assertSame('cookie', $this->auditRow($response)['mechanism']);
    }

    public function testASubscriberAskingForAnAdministratorCapabilityIsForbiddenWithNoData(): void
    {
        $response = $this->asSubscriberByCookie('profile.admin@v1');

        self::assertSame('joos.forbidden', $response['code']);
        self::assertNull($response['body']);
        self::assertSame(0, $response['runs']);
        self::assertIsString($response['encoded']);
        self::assertStringNotContainsString(self::SECRET, $response['encoded']);
        self::assertStringNotContainsString('Ada', $response['encoded']);
        self::assertStringNotContainsString('ada@example.test', $response['encoded']);
        self::assertSame('joos.forbidden', $this->auditRow($response)['code']);
        self::assertSame(self::$users['subscriber']['id'], $this->auditRow($response)['actor']);
    }

    public function testAnAdministratorMayCallTheAdministratorCapability(): void
    {
        $response = $this->asAdministratorByApplicationPassword('profile.admin@v1');

        self::assertNull($response['code']);
        self::assertSame(1, $response['runs']);
        self::assertSame(['name', 'email', 'secret'], array_keys($this->fields($response)));
    }

    public function testAnAnonymousCallerOfAPublicCapabilitySeesOnlyTheFieldsWithoutAPolicy(): void
    {
        $response = $this->anonymously('profile.public@v1');

        self::assertNull($response['code']);
        self::assertSame(['name'], array_keys($this->fields($response)));
        self::assertSame('anonymous', $this->auditRow($response)['mechanism']);
    }

    public function testACookieWithoutANonceIsAnonymousSoAPrivateCapabilityIs401(): void
    {
        $response = $this->request(
            "\$server = joos_cookie_server({$this->id('administrator')}, false);",
            'profile.get@v1',
        );

        self::assertSame('joos.unauthenticated', $response['code']);
        self::assertNull($response['body']);
        self::assertSame('anonymous', $this->auditRow($response)['mechanism']);
    }

    public function testACookieWithAForgedNonceIs401AndTheCallerIsNotKnown(): void
    {
        $response = $this->request(
            "\$server = joos_cookie_server({$this->id('administrator')}, true, 'forged0000');",
            'profile.public@v1',
        );

        self::assertSame('joos.unauthenticated', $response['code']);
        self::assertNull($response['body']);
        self::assertSame(0, $response['runs']);
        self::assertNull($this->auditRow($response)['actor']);
    }

    public function testAWrongApplicationPasswordIs401EvenOnAPublicCapability(): void
    {
        $login = self::$users['administrator']['login'];
        $response = $this->request(
            "\$server = ['PHP_AUTH_USER' => " . var_export($login, true) . ", 'PHP_AUTH_PW' => 'not the password'];",
            'profile.public@v1',
        );

        self::assertSame('joos.unauthenticated', $response['code']);
        self::assertNull($response['body']);
        self::assertSame(0, $response['runs']);
    }

    private function id(string $role): int
    {
        return self::$users[$role]['id'];
    }

    /**
     * @return array<string, mixed>
     */
    private function asAdministratorByApplicationPassword(string $key): array
    {
        return $this->request($this->applicationPassword('administrator'), $key);
    }

    /**
     * @return array<string, mixed>
     */
    private function asSubscriberByCookie(string $key): array
    {
        return $this->request("\$server = joos_cookie_server({$this->id('subscriber')}, true);", $key);
    }

    /**
     * @return array<string, mixed>
     */
    private function anonymously(string $key): array
    {
        return $this->request('$server = [];', $key);
    }

    private function applicationPassword(string $role): string
    {
        $user = self::$users[$role];

        return '$server = [\'PHP_AUTH_USER\' => ' . var_export($user['login'], true)
            . ', \'PHP_AUTH_PW\' => ' . var_export($user['password'], true) . '];';
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $serverStatement, string $key): array
    {
        return Site::evaluate(
            self::HELPERS . "\n" . $serverStatement . "\njoos_result(joos_dispatch(\$server, "
            . var_export($key, true) . '));',
        );
    }

    /**
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     */
    private function fields(array $response): array
    {
        $body = $response['body'];
        self::assertIsArray($body);

        /** @var array<string, mixed> $body */
        return $body;
    }

    /**
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     */
    private function auditRow(array $response): array
    {
        $rows = $response['audit'];
        self::assertIsArray($rows);
        self::assertCount(1, $rows);
        self::assertIsArray($rows[0]);

        /** @var array<string, mixed> $row */
        $row = $rows[0];

        return $row;
    }
}
