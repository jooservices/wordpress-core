import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { ModulesScreen } from './components/ModulesScreen.tsx';
import { StatusScreen } from './components/StatusScreen.tsx';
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
	 * in `requires` is that capability's, and a test of the PHP side compares the two, so
	 * a screen can never ask for a different right than the API it reads.
	 */
	readonly reads: string | null;
	readonly render: () => ReactNode;
}

/**
 * The screens of the application. The first needs nothing and is where every caller
 * lands. The audit, tokens and runner screens are added here, each by its own ticket, with
 * the policy their data needs.
 */
export const SCREENS: readonly AppScreen[] = [
	{
		id: 'overview',
		title: __( 'Overview', 'joos' ),
		requires: null,
		reads: null,
		render: () => (
			<p>
				{ __(
					'JOOservices Core is running. Choose a screen to look closer.',
					'joos'
				) }
			</p>
		),
	},
	{
		id: 'status',
		title: __( 'Status', 'joos' ),
		requires: 'manage_options',
		reads: 'status.get@v1',
		render: () => <StatusScreen />,
	},
	{
		id: 'modules',
		title: __( 'Modules', 'joos' ),
		requires: 'activate_plugins',
		reads: 'module.list@v1',
		render: () => <ModulesScreen />,
	},
];
