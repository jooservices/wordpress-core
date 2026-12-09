<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JOOWP-132 on a disposable WordPress: what capability.effective@v1 answers, who may ask
 * it, and what happens to the cached answer when a capability moves.
 *
 * AC2 is the point of the suite: WordPress itself is asked about every capability the
 * answer names, with user_can, in the site, so the two cannot drift. A reimplementation
 * of map_meta_cap would pass a test written any other way.
 */
final class EffectiveCapabilitiesTest extends TestCase
{
    private const ROUTE = '/wp-json/joos/v1/capabilities/capability/effective/v1';

    private const GRANT = '/wp-json/joos/v1/capabilities/capability/grant/v1';

    private const REVOKE = '/wp-json/joos/v1/capabilities/capability/revoke/v1';

    /** @var array{id: int, login: string, password: string} */
    private static array $administrator;

    /** @var array{id: int, login: string, password: string} */
    private static array $subscriber;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        self::$baseUrl = 'http://127.0.0.1:' . self::port();

        $run = bin2hex(random_bytes(4));
        /** @var array{administrator: array{id: int, login: string, password: string}, subscriber: array{id: int, login: string, password: string}} $users */
        $users = Site::evaluate(
            '$run = ' . var_export($run, true) . ";\n"
            . <<<'PHP'
            add_filter('wp_is_application_passwords_available', '__return_true');
            $active = get_option('active_plugins');
            $active = is_array($active) ? $active : [];
            if (!in_array(JOOS_PLUGIN, $active, true)) {
                $active[] = JOOS_PLUGIN;
                update_option('active_plugins', $active);
            }
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            $users = [];
            foreach (['administrator', 'subscriber'] as $role) {
                $login = 'joos132-' . $role . '-' . $run;
                $id = wp_insert_user([
                    'user_login' => $login,
                    'user_pass' => wp_generate_password(24),
                    'user_email' => $login . '@example.test',
                    'role' => $role,
                ]);
                if (is_wp_error($id)) {
                    throw new RuntimeException($id->get_error_message());
                }
                $password = WP_Application_Passwords::create_new_application_password($id, ['name' => 'joos132']);
                $users[$role] = ['id' => $id, 'login' => $login, 'password' => $password[0]];
            }
            joos_result($users);
            PHP,
        );
        self::$administrator = $users['administrator'];
        self::$subscriber = $users['subscriber'];
    }

    public static function tearDownAfterClass(): void
    {
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAC2EveryEntryAgreesWithUserCanForTheSameUser(): void
    {
        foreach ([self::$administrator, self::$subscriber] as $user) {
            $answer = $this->get(self::ROUTE . '?user=' . $user['id']);
            self::assertSame(200, $answer['status'], (string) json_encode($answer['body']));
            $capabilities = $this->capabilitiesOf($answer);
            self::assertNotSame([], $capabilities, 'Every WordPress user holds something.');

            $verdicts = $this->whatWordPressSays($user['id'], array_keys($capabilities));

            // Every capability the answer names, WordPress agrees the user has.
            self::assertSame(
                array_fill_keys(array_keys($capabilities), true),
                $verdicts,
                'capability.effective@v1 named a capability user_can() denies.',
            );
        }
    }

    public function testAC2TheAnswerIsTheWholeSetAndNotJustASubsetOfIt(): void
    {
        // Asking WordPress only about the names the answer already holds would pass a
        // reader that left a capability out. The candidates are collected from the user's
        // own maps in the site, filtered by user_can, and the whole set is compared.
        foreach ([self::$administrator, self::$subscriber] as $user) {
            $expected = $this->whatWordPressGrants($user['id']);
            $answered = array_keys($this->capabilitiesOf($this->get(self::ROUTE . '?user=' . $user['id'])));

            sort($expected);
            sort($answered);

            self::assertSame($expected, $answered, 'The answer is not the set WordPress itself would honour.');
        }
    }

    public function testAC2ACapabilityTheAnswerLeavesOutIsOneWordPressAlsoRefuses(): void
    {
        $answer = $this->get(self::ROUTE . '?user=' . self::$subscriber['id']);
        $held = $this->capabilitiesOf($answer);
        $absent = array_values(array_diff(
            ['manage_options', 'edit_others_posts', 'promote_users', 'activate_plugins', 'edit_theme_options'],
            array_keys($held),
        ));
        self::assertNotSame([], $absent);

        self::assertSame(
            array_fill_keys($absent, false),
            $this->whatWordPressSays(self::$subscriber['id'], $absent),
        );
    }

    public function testAC1TheSourceOfEachCapabilityIsReportedAndAGrantOnTheUserShowsAsSuch(): void
    {
        $granted = $this->post(self::GRANT, [
            'capability' => 'edit_theme_options',
            'user' => self::$subscriber['id'],
        ]);
        self::assertSame(200, $granted['status'], (string) json_encode($granted['body']));

        try {
            $held = $this->capabilitiesOf($this->get(self::ROUTE . '?user=' . self::$subscriber['id']));

            // The role gives read; the grant above gives edit_theme_options directly.
            self::assertSame('role', $held['read'] ?? null);
            self::assertSame('user', $held['edit_theme_options'] ?? null);
        } finally {
            $this->post(self::REVOKE, [
                'capability' => 'edit_theme_options',
                'user' => self::$subscriber['id'],
            ]);
        }
    }

    public function testAC1ACapabilityAPluginAddsThroughTheFilterIsMarkedAsComingFromAFilter(): void
    {
        // A must-use plugin widening a user's capabilities is exactly what the filter is
        // for, and Core must report it as neither the role's nor the user's own.
        $held = Site::evaluate(
            '$id = ' . var_export(self::$subscriber['id'], true) . ";\n"
            . <<<'PHP'
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
            add_filter('user_has_cap', static function (array $allcaps): array {
                $allcaps['joos132_from_a_filter'] = true;

                return $allcaps;
            });
            $capabilities = new \JOOservices\Core\Adapter\WordPress\Roles\WordPressCapabilities();
            joos_result(['held' => $capabilities->effectiveFor($id)]);
            PHP,
        );

        $capabilities = $held['held'] ?? null;
        self::assertIsArray($capabilities);
        self::assertSame('filter', $capabilities['joos132_from_a_filter'] ?? null);
        self::assertSame('role', $capabilities['read'] ?? null);
    }

    public function testAC1ACapabilityGrantedOnlyWhenItIsAskedAboutIsStillReported(): void
    {
        // A plugin that answers user_has_cap for one capability at a time grants nothing
        // in a map asked with no capability in question. WordPress still honours such a
        // grant, so the answer has to come from user_can and not from that map. The role
        // holds the name as false, which is how the capability is a candidate at all: a
        // name in no map anywhere cannot be enumerated by anyone, Core included.
        $held = Site::evaluate(
            '$id = ' . var_export(self::$subscriber['id'], true) . ";\n"
            . <<<'PHP'
            require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
            get_role('subscriber')->add_cap('joos132_conditional', false);
            add_filter('user_has_cap', static function (array $allcaps, array $caps): array {
                if (($caps[0] ?? null) === 'joos132_conditional') {
                    $allcaps['joos132_conditional'] = true;
                }

                return $allcaps;
            }, 10, 2);
            $capabilities = new \JOOservices\Core\Adapter\WordPress\Roles\WordPressCapabilities();
            $held = $capabilities->effectiveFor($id);
            $wordPressAgrees = user_can(get_userdata($id), 'joos132_conditional');
            get_role('subscriber')->remove_cap('joos132_conditional');
            joos_result(['held' => $held, 'wordPressAgrees' => $wordPressAgrees]);
            PHP,
        );

        $capabilities = $held['held'] ?? null;

        self::assertTrue($held['wordPressAgrees'] ?? null, 'WordPress itself must grant it for this to mean anything.');
        self::assertIsArray($capabilities);
        self::assertSame('filter', $capabilities['joos132_conditional'] ?? null);
    }

    public function testAC3ASubscriberReadsItselfAndIsRefusedAnotherUser(): void
    {
        $own = $this->get(self::ROUTE, self::$subscriber);

        self::assertSame(200, $own['status'], (string) json_encode($own['body']));
        $data = $own['body']['data'] ?? null;
        self::assertIsArray($data);
        self::assertSame(self::$subscriber['id'], $data['user'] ?? null);

        $other = $this->get(self::ROUTE . '?user=' . self::$administrator['id'], self::$subscriber);

        self::assertSame(403, $other['status']);
        self::assertSame('joos.forbidden', $other['body']['code'] ?? null);
    }

    public function testAC4AGrantARevokeAndARoleChangeEachDropTheCachedAnswer(): void
    {
        // One process from end to end: the disposable site has no persistent object
        // cache, so an entry written by one request is gone before the next one starts
        // and a cache proved across processes would prove nothing.
        $result = Site::evaluate(self::cacheRun(self::$administrator['id'], self::$subscriber['id']));

        self::assertTrue($result['cachedAfterRead'] ?? null, 'The read must leave its answer in the cache.');
        self::assertFalse($result['cachedAfterGrant'] ?? null, 'A grant must drop the cached answer.');
        self::assertSame('user', $result['sourceAfterGrant'] ?? null);
        self::assertFalse($result['cachedAfterRevoke'] ?? null, 'A revoke must drop the cached answer.');
        self::assertFalse($result['heldAfterRevoke'] ?? null);
        self::assertTrue($result['cachedBeforeRoleChange'] ?? null);
        self::assertFalse($result['cachedAfterRoleChange'] ?? null, 'A WordPress role change must drop it too.');
    }

    public function testACachedAnswerIsUsedRatherThanRecomputedWhileItStands(): void
    {
        $result = Site::evaluate(self::cacheRun(self::$administrator['id'], self::$subscriber['id']));

        // The map was rewritten with SQL, so no hook fired anywhere: that is the only
        // way left to tell a cached answer from a recomputed one.
        self::assertFalse($result['sawTheChangeWhileCached'] ?? null);
        self::assertTrue($result['sawTheChangeAfterInvalidation'] ?? null);
    }

    public function testACapabilityWrittenStraightOntoTheUserOrTheRoleIsNotServedStale(): void
    {
        // add_cap and remove_cap fire no user event at all: they write the user's own map
        // as meta, or the site's roles as an option. A cached answer that outlived them
        // would report a capability the user no longer holds, or hide one it now does.
        $result = Site::evaluate(self::cacheRun(self::$administrator['id'], self::$subscriber['id']));

        self::assertFalse($result['cachedAfterUserCapWrite'] ?? null, 'add_cap must drop the cached answer.');
        self::assertTrue($result['heldAfterUserCapWrite'] ?? null);
        self::assertTrue($result['cachedBeforeRoleCapWrite'] ?? null);
        self::assertFalse(
            $result['cachedAfterRoleCapWrite'] ?? null,
            'A capability added to the role must drop the cached answer.',
        );
        self::assertTrue($result['heldAfterRoleCapWrite'] ?? null);
    }

    /**
     * One PHP process: a read that fills the cache, a grant and a revoke through the
     * real handlers, a role change made the way WordPress itself makes one, and the
     * cache asked through the port after each.
     */
    private static function cacheRun(int $administratorId, int $subscriberId): string
    {
        return '$administratorId = ' . var_export($administratorId, true)
            . ';$subscriberId = ' . var_export($subscriberId, true) . ";\n"
            . <<<'PHP'
        require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';

        use JOOservices\Core\Capability\Contract\CapabilityKey;
        use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
        use JOOservices\Core\Kernel\Kernel;
        use JOOservices\Core\Persistence\Cache\CachePort;

        define('WP_CLI', true);
        wp_set_current_user($administratorId);

        $dispatcher = Kernel::container()->get(CapabilityDispatcher::class);
        $cache = Kernel::container()->get(CachePort::class);
        $read = static function (int $user) use ($dispatcher): array {
            $response = $dispatcher->dispatch(CapabilityKey::fromString('capability.effective@v1'), ['user' => $user]);

            return is_array($response->body) ? $response->body : [];
        };
        $cached = static fn (int $user): bool => $cache->get('joos_effective_capabilities', (string) $user) !== null;
        $out = [];

        $read($subscriberId);
        $out['cachedAfterRead'] = $cached($subscriberId);

        // A change nothing can hear about: the row is written with SQL, so no option,
        // meta or user hook fires at all. WordPress's own meta cache is dropped so that
        // user_can sees the new map; only Core's answer is left standing on the old one.
        global $wpdb;
        $metaKey = $wpdb->get_blog_prefix() . 'capabilities';
        $stored = get_user_meta($subscriberId, $metaKey, true);
        $widened = is_array($stored) ? $stored : [];
        $widened['joos132_outside_change'] = true;
        $wpdb->update(
            $wpdb->usermeta,
            ['meta_value' => serialize($widened)],
            ['user_id' => $subscriberId, 'meta_key' => $metaKey],
        );
        wp_cache_delete($subscriberId, 'user_meta');
        $out['sawTheChangeWhileCached'] = array_key_exists(
            'joos132_outside_change',
            $read($subscriberId)['capabilities'] ?? [],
        );
        $cache->invalidate('joos_effective_capabilities');
        $out['sawTheChangeAfterInvalidation'] = array_key_exists(
            'joos132_outside_change',
            $read($subscriberId)['capabilities'] ?? [],
        );
        unset($widened['joos132_outside_change']);
        $wpdb->update(
            $wpdb->usermeta,
            ['meta_value' => serialize($widened)],
            ['user_id' => $subscriberId, 'meta_key' => $metaKey],
        );
        wp_cache_delete($subscriberId, 'user_meta');
        $cache->invalidate('joos_effective_capabilities');

        // add_cap and remove_cap write that same map through WordPress, which fires the
        // meta hooks: those the listener does hear, so the answer is dropped at once.
        $read($subscriberId);
        (new WP_User($subscriberId))->add_cap('joos132_user_cap');
        $out['cachedAfterUserCapWrite'] = $cached($subscriberId);
        $out['heldAfterUserCapWrite'] = array_key_exists(
            'joos132_user_cap',
            $read($subscriberId)['capabilities'] ?? [],
        );
        (new WP_User($subscriberId))->remove_cap('joos132_user_cap');

        // A role's own add_cap writes the roles option, which fires no user event: the
        // option hook is what keeps the answer from standing on the old role.
        $read($subscriberId);
        $out['cachedBeforeRoleCapWrite'] = $cached($subscriberId);
        get_role('subscriber')->add_cap('joos132_role_cap');
        $out['cachedAfterRoleCapWrite'] = $cached($subscriberId);
        $out['heldAfterRoleCapWrite'] = array_key_exists(
            'joos132_role_cap',
            $read($subscriberId)['capabilities'] ?? [],
        );
        get_role('subscriber')->remove_cap('joos132_role_cap');
        $cache->invalidate('joos_effective_capabilities');

        $read($subscriberId);
        $dispatcher->dispatch(
            CapabilityKey::fromString('capability.grant@v1'),
            ['capability' => 'edit_theme_options', 'user' => $subscriberId],
        );
        $out['cachedAfterGrant'] = $cached($subscriberId);
        $out['sourceAfterGrant'] = $read($subscriberId)['capabilities']['edit_theme_options'] ?? null;

        $dispatcher->dispatch(
            CapabilityKey::fromString('capability.revoke@v1'),
            ['capability' => 'edit_theme_options', 'user' => $subscriberId],
        );
        $out['cachedAfterRevoke'] = $cached($subscriberId);
        $out['heldAfterRevoke'] = array_key_exists(
            'edit_theme_options',
            $read($subscriberId)['capabilities'] ?? [],
        );

        $read($subscriberId);
        $out['cachedBeforeRoleChange'] = $cached($subscriberId);
        // A real change of role: WP_User::set_role returns early when the user already
        // holds exactly that role, so setting subscriber on a subscriber fires nothing.
        (new WP_User($subscriberId))->set_role('contributor');
        $out['cachedAfterRoleChange'] = $cached($subscriberId);
        (new WP_User($subscriberId))->set_role('subscriber');

        joos_result($out);
        PHP;
    }

    /**
     * Every capability WordPress itself grants this user, collected in the site from the
     * user's own maps and from the role maps behind them, and filtered by user_can. Role
     * names live in those maps beside the capabilities, so they are taken out: they are
     * not capabilities, which is the one thing the reader has to know.
     *
     * @return list<string>
     */
    private function whatWordPressGrants(int $userId): array
    {
        /** @var array{granted?: list<string>} $answer */
        $answer = Site::evaluate('$id = ' . var_export($userId, true) . ";\n" . <<<'PHP'
            $user = get_userdata($id);
            $roles = $user->roles;
            $names = array_keys($user->allcaps);
            foreach ($roles as $slug) {
                $role = get_role($slug);
                $names = array_merge($names, $role === null ? [] : array_keys($role->capabilities));
            }
            // WordPress itself grants a few capabilities only through its own user_has_cap
            // filters - install_languages, resume_plugins, resume_themes and
            // view_site_health_checks - so a candidate list without them is incomplete
            // before anything of Core is involved.
            $filtered = apply_filters('user_has_cap', $user->allcaps, [], [], $user);
            $names = array_merge($names, is_array($filtered) ? array_keys($filtered) : []);
            $granted = [];
            foreach (array_unique($names) as $name) {
                if (!in_array($name, $roles, true) && user_can($user, $name)) {
                    $granted[] = $name;
                }
            }
            joos_result(['granted' => array_values($granted)]);
            PHP);

        return $answer['granted'] ?? [];
    }

    /**
     * What WordPress itself says about each capability for one user.
     *
     * @param list<string> $capabilities
     * @return array<string, bool>
     */
    private function whatWordPressSays(int $userId, array $capabilities): array
    {
        $answer = Site::evaluate(
            '$id = ' . var_export($userId, true) . ';$names = ' . var_export($capabilities, true) . ";\n"
            . <<<'PHP'
            $user = get_userdata($id);
            $verdicts = [];
            foreach ($names as $name) {
                $verdicts[$name] = user_can($user, $name);
            }
            joos_result(['verdicts' => $verdicts]);
            PHP,
        );
        $verdicts = $answer['verdicts'] ?? null;
        self::assertIsArray($verdicts);

        /** @var array<string, bool> $verdicts */
        return $verdicts;
    }

    /**
     * The capability map of one answer.
     *
     * @param array{status: int, headers: array<string, string>, body: array<mixed>} $response
     * @return array<string, string>
     */
    private function capabilitiesOf(array $response): array
    {
        $data = $response['body']['data'] ?? null;
        self::assertIsArray($data);
        $capabilities = $data['capabilities'] ?? null;
        self::assertIsArray($capabilities);

        /** @var array<string, string> $capabilities */
        return $capabilities;
    }

    /**
     * @param array{id: int, login: string, password: string}|null $as
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function get(string $path, ?array $as = null): array
    {
        return $this->request('GET', $path, $as ?? self::$administrator, null);
    }

    /**
     * @param array<string, mixed> $body
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function post(string $path, array $body): array
    {
        return $this->request('POST', $path, self::$administrator, $body);
    }

    /**
     * @param array{id: int, login: string, password: string} $user
     * @param array<string, mixed>|null $body
     * @return array{status: int, headers: array<string, string>, body: array<mixed>}
     */
    private function request(string $method, string $path, array $user, ?array $body): array
    {
        $headers = [
            'Accept: application/json, application/problem+json',
            'Authorization: Basic ' . base64_encode($user['login'] . ':' . $user['password']),
        ];
        $options = [
            'method' => $method,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
        ];

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $options['content'] = (string) json_encode($body, JSON_THROW_ON_ERROR);
        }

        $options['header'] = implode("\r\n", $headers);
        $stream = fopen(self::$baseUrl . $path, 'r', false, stream_context_create(['http' => $options]));

        if ($stream === false) {
            throw new RuntimeException('The disposable site did not answer ' . $path . '.');
        }

        $raw = stream_get_contents($stream);
        $wrapper = stream_get_meta_data($stream)['wrapper_data'] ?? [];
        fclose($stream);
        $status = 0;
        $seen = [];

        foreach (is_array($wrapper) ? $wrapper : [] as $line) {
            if (!is_string($line)) {
                continue;
            }

            if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $matches) === 1) {
                $status = (int) $matches[1];
                continue;
            }

            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $seen[strtolower(trim($name))] = trim($value);
            }
        }

        $decoded = json_decode(is_string($raw) ? $raw : '', true);

        return ['status' => $status, 'headers' => $seen, 'body' => is_array($decoded) ? $decoded : []];
    }

    private static function port(): int
    {
        $fromEnvironment = getenv('WP_TEST_ENV_FILE');
        $envFile = is_string($fromEnvironment) && $fromEnvironment !== ''
            ? $fromEnvironment
            : dirname(__DIR__, 2) . '/.env.test';
        $lines = file($envFile, FILE_IGNORE_NEW_LINES);

        foreach ($lines === false ? [] : $lines as $line) {
            if (str_starts_with($line, 'WP_TEST_PORT=')) {
                return (int) trim(substr($line, strlen('WP_TEST_PORT=')), "\"'");
            }
        }

        throw new RuntimeException('WP_TEST_PORT is missing from the test environment file.');
    }
}
