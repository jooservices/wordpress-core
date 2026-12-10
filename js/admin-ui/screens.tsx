import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import type { Screen } from './router.ts';

/**
 * A screen of the application: the entry the router offers, and what it draws.
 *
 * The router knows an id, a title and the policy a caller must hold. What a screen draws
 * is kept beside it here, so adding a screen is adding one entry and nothing in the shell
 * changes.
 */
export interface AppScreen extends Screen {
	readonly render: () => ReactNode;
}

/**
 * The screens of the application. The first needs nothing and is where every caller
 * lands. The modules, status, audit, tokens and runner screens are added here, each by
 * its own ticket, with the policy their data needs.
 */
export const SCREENS: readonly AppScreen[] = [
	{
		id: 'overview',
		title: __( 'Overview', 'joos' ),
		requires: null,
		render: () => (
			<p>
				{ __(
					'JOOservices Core is running. Choose a screen to look closer.',
					'joos'
				) }
			</p>
		),
	},
];
