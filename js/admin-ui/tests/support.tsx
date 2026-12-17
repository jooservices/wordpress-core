import { RegistryProvider, createRegistry } from '@wordpress/data';
import type { CoreProblem, StatusGetV1Output } from '@jooservices/core-client';
import type { ReactNode } from 'react';
import { createAdminStore, type AdminApi } from '../store.ts';
import { draw, type Drawn } from './render.tsx';

/** A refusal as Core answers one, for the tests that need a read to fail. */
export const forbidden: CoreProblem = {
	type: 'urn:joos:problem:forbidden',
	title: 'Forbidden',
	status: 403,
	detail: 'The caller may not run this capability.',
	instance: '/joos/v1/capabilities/capability/effective/v1',
	code: 'joos.forbidden',
};

/** What a healthy installation reports about itself. */
export const healthy: StatusGetV1Output = {
	core: { version: '0.1.0' },
	php: { version: '8.3.12', minimum: '8.3.0', supported: true },
	wordpress: { version: '7.1.5', minimum: '6.9.0', supported: true },
	schema: { up_to_date: true, pending: [] },
	container: { compiled: true },
	modules: { total: 0, states: {} },
};

/** What issuing a token answers: the one time its value is shown. */
export const issued = {
	id: 9,
	token: 'a'.repeat( 64 ),
	label: 'Build bot',
	capabilities: [ 'settings.get@v1' ],
	expires_at: null,
};

/**
 * A client that answers every call the application makes, with answers a test overrides
 * one at a time.
 *
 * @param overrides the calls this test answers differently
 */
export function api( overrides: Partial< AdminApi > = {} ): AdminApi {
	return {
		statusGetV1: async () => healthy,
		capabilityEffectiveV1: async () => ( {
			user: 7,
			capabilities: { read: 'role', manage_options: 'role' },
		} ),
		moduleListV1: async () => ( { items: [], next: null } ),
		auditListV1: async () => ( { items: [], next: null } ),
		tokenListV1: async () => ( { items: [], next: null } ),
		capabilityListV1: async () => ( { items: [], next: null } ),
		tokenIssueV1: async () => issued,
		tokenRevokeV1: async ( { id } ) => ( { id, revoked: true } ),
		execute: async () => ( {} ),
		...overrides,
	};
}

/**
 * Draws something that reads the store, against a store bound to this client and its own
 * registry, so one test never sees what another loaded.
 *
 * @param client the client the store reads through
 * @param ui     what to draw
 */
export async function drawWithStore(
	client: AdminApi,
	ui: ReactNode
): Promise< Drawn > {
	const registry = createRegistry();
	registry.register( createAdminStore( client ) );

	return draw(
		<RegistryProvider value={ registry }>{ ui }</RegistryProvider>
	);
}

/**
 * A client that answers like {@link api} and records the name of every call it receives,
 * so a test can say which capabilities a screen asked of the site.
 *
 * @param overrides the calls this test answers differently
 */
export function recorded( overrides: Partial< AdminApi > = {} ): {
	client: AdminApi;
	calls: string[];
} {
	const calls: string[] = [];
	const base = api( overrides );
	const client = Object.fromEntries(
		Object.entries( base ).map( ( [ name, call ] ) => [
			name,
			( ...args: unknown[] ) => {
				calls.push( name );

				return ( call as ( ...given: unknown[] ) => unknown )(
					...args
				);
			},
		] )
	) as unknown as AdminApi;

	return { client, calls };
}
