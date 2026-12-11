import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { policyOf, type CapabilityKey } from './availability.ts';
import { AuditScreen } from './components/AuditScreen.tsx';
import { ModulesScreen } from './components/ModulesScreen.tsx';
import { OverviewScreen } from './components/OverviewScreen.tsx';
import { RunnerScreen } from './components/RunnerScreen.tsx';
import { StatusScreen } from './components/StatusScreen.tsx';
import { TokensScreen } from './components/TokensScreen.tsx';
import type { Screen } from './router.ts';

/**
 * A screen of the application: the entry the router offers, and what it draws.
 *
 * The router knows an id, a title and the policy a caller must hold. What a screen draws
 * is kept beside it here, so adding a screen is adding one entry and nothing in the shell
 * changes.
 */
export interface AppScreen extends Screen {
	/**
	 * The capability whose answer the screen shows, or null when it shows none. The policy
	 * a screen needs is that capability's, taken from the one list the application keeps and
	 * a test of the PHP side compares with the contracts, so a screen can never ask for a
	 * different right than the API it reads.
	 */
	readonly reads: CapabilityKey | null;
	readonly render: () => ReactNode;
}

/**
 * One screen, with the right it needs derived from the capability it reads.
 *
 * @param id     the path segment that addresses it
 * @param title  its name in the navigation
 * @param reads  the capability whose answer it shows, or null when it shows none
 * @param render what it draws
 */
function screen(
	id: string,
	title: string,
	reads: CapabilityKey | null,
	render: () => ReactNode
): AppScreen {
	return {
		id,
		title,
		requires: reads === null ? null : policyOf( reads ),
		reads,
		render,
	};
}

/**
 * The screens of the application. The first needs nothing and is where every caller
 * lands.
 */
export const SCREENS: readonly AppScreen[] = [
	screen( 'overview', __( 'Overview', 'joos' ), null, () => (
		<OverviewScreen />
	) ),
	screen( 'status', __( 'Status', 'joos' ), 'status.get@v1', () => (
		<StatusScreen />
	) ),
	screen( 'modules', __( 'Modules', 'joos' ), 'module.list@v1', () => (
		<ModulesScreen />
	) ),
	screen( 'audit', __( 'Audit', 'joos' ), 'audit.list@v1', () => (
		<AuditScreen />
	) ),
	screen( 'tokens', __( 'Tokens', 'joos' ), 'token.list@v1', () => (
		<TokensScreen />
	) ),
	screen( 'runner', __( 'Runner', 'joos' ), 'capability.list@v1', () => (
		<RunnerScreen />
	) ),
];
