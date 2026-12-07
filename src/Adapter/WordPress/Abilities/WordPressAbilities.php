<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Abilities;

use Closure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Pipeline\PublicAccess;
use JOOservices\Core\Error\Catalogue;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Identity\PolicyAuthority;
use WP_Error;

/**
 * Exposes capabilities as WordPress abilities.
 *
 * A capability whose contract enables Abilities exposure is registered on
 * wp_abilities_api_init, and is listed in the abilities endpoint only when its contract also
 * asks to be shown in REST: WordPress lists nothing without meta.show_in_rest, as measured in
 * docs/evidence/phase-0.md. Running an ability goes through the capability dispatcher, the
 * only entry a transport gets, so validation, policy and execution are the pipeline's.
 *
 * Whether a caller may see or use an ability is asked of the same PolicyAuthority the policy
 * stage asks, on every read: WordPress stays the authority on its own capabilities.
 *
 * The contracts are read when the hook fires, not when this is built, because modules
 * register their capabilities after the kernel boots.
 */
final class WordPressAbilities
{
    public const CATEGORY = 'joos';

    public const CATEGORIES_HOOK = 'wp_abilities_api_categories_init';

    public const REGISTER_HOOK = 'wp_abilities_api_init';

    /**
     * @param Closure(): iterable<CapabilityContract> $contracts
     */
    public function __construct(
        private readonly Closure $contracts,
        private readonly AbilityDefinition $definitions,
        private readonly PolicyAuthority $authority,
        private readonly CapabilityDispatcher $dispatcher,
    ) {
    }

    /**
     * Hook the registration. Returns false, and hooks nothing, on a WordPress that has no
     * Abilities API: there is then no surface to expose, which is not an error. Core's
     * floor is 6.9, which has it; this guards a site that removed it or a future change.
     */
    public function listen(): bool
    {
        if (!function_exists('wp_register_ability')) {
            return false;
        }

        add_action(self::CATEGORIES_HOOK, [$this, 'registerCategory']);
        add_action(self::REGISTER_HOOK, [$this, 'registerAbilities']);

        return true;
    }

    public function registerCategory(): void
    {
        self::requireHook(self::CATEGORIES_HOOK, 'The ability category');

        // A category that is already there is not a failure, and WordPress refuses a
        // second registration of the same slug. Two plugins may each ship Core, and the
        // kernel registers on every request, so throwing here would take a sound site
        // down for a category that is present and correct.
        if (wp_get_ability_category(self::CATEGORY) !== null) {
            return;
        }

        $category = wp_register_ability_category(self::CATEGORY, [
            'label' => 'JOOservices Core',
            'description' => 'Capabilities declared through JOOservices Core.',
        ]);

        if ($category === null) {
            throw new AbilityRegistrationException(
                sprintf('WordPress refused the ability category "%s".', self::CATEGORY),
            );
        }
    }

    public function registerAbilities(): void
    {
        self::requireHook(self::REGISTER_HOOK, 'Abilities');

        foreach (($this->contracts)() as $contract) {
            if (!$contract->exposure->abilities->enabled) {
                continue;
            }

            $arguments = $this->definitions->arguments(
                $contract,
                self::CATEGORY,
                fn (mixed $input = null): mixed => $this->execute($contract, $input),
                fn (): bool => $this->callerMayUse($contract),
            );
            $arguments['ability_class'] = CallerScopedAbility::class;
            $name = self::nameFor($contract);

            // Already registered is not a failure, for the same reason the category is
            // not: WordPress refuses a second registration of one name, the kernel
            // registers on every request, and two plugins may each ship Core. What a
            // caller may see is decided per request by CallerScopedAbility, not here.
            if (wp_get_ability($name) !== null) {
                continue;
            }

            if (wp_register_ability($name, $arguments) === null) {
                throw new AbilityRegistrationException(
                    sprintf('WordPress refused the ability "%s" for capability %s.', $name, $contract->key->toString()),
                );
            }
        }
    }

    /**
     * The ability name is read through this method, and not from AbilityName::for inline
     * above, because PHP compiles a static call to a class that is already loaded one
     * opcode shorter than the same call to a class that is not. Inline, the loop's
     * compiled shape therefore depends on what else a process has loaded, and a coverage
     * run that merges both shapes reports branches no test can reach: measured on PHP 8.3
     * with Xdebug 3.5, registerAbilities reported 14 branches of which 4 were unreachable,
     * against 10 that every test covers once the call sits here.
     */
    private static function nameFor(CapabilityContract $contract): string
    {
        return AbilityName::for($contract->key);
    }

    private static function requireHook(string $hook, string $what): void
    {
        // WordPress itself ignores a registration made elsewhere, with a notice only a
        // developer sees. Doing nothing silently would leave a capability missing from the
        // endpoint with no explanation, so the attempt is refused where it is made.
        if (!doing_action($hook)) {
            throw new AbilityRegistrationException(
                sprintf('%s can only be registered while the %s action runs.', $what, $hook),
            );
        }
    }

    private function callerMayUse(CapabilityContract $contract): bool
    {
        if (PublicAccess::allows($contract)) {
            return true;
        }

        return $this->authority->permits($this->caller(), $contract->requiredPolicy);
    }

    private function caller(): Actor
    {
        $id = get_current_user_id();

        if ($id < 1) {
            return Actor::anonymous();
        }

        // WordPress has already authenticated the request. The decision asks only about the
        // user, so the mechanism is recorded for what it can be told from.
        return Actor::authenticated(
            $id,
            rest_get_authenticated_app_password() === null ? Mechanism::COOKIE : Mechanism::APPLICATION_PASSWORD,
        );
    }

    private function execute(CapabilityContract $contract, mixed $input): mixed
    {
        $response = $this->dispatcher->dispatch($contract->key, $input);

        if ($response->problemCode === null) {
            return $response->body;
        }

        $entry = Catalogue::entry($response->problemCode);
        $errors = array_map(
            static fn (FieldError $error): array => [
                'path' => $error->path(),
                'code' => $error->code(),
                'message' => $error->message(),
            ],
            $response->fieldErrors,
        );

        $data = ['status' => $entry['status'], 'detail' => $entry['detail'], 'errors' => $errors];

        return new WP_Error($response->problemCode, $entry['title'], $data);
    }
}
