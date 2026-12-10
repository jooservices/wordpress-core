/**
 * The data layer: what the application knows about the site, loaded once through the
 * generated client and kept in a store the screens read.
 *
 * The client is handed in, so these tests give it answers and refusals and read what the
 * store made of them. Nothing here reaches a site: that is what the browser run is for.
 */

import { test } from 'vitest';
import assert from 'node:assert/strict';
import { createRegistry } from '@wordpress/data';
import { CoreError, type CoreProblem } from '@jooservices/core-client';
import { createAdminStore, type AdminApi } from '../store.ts';

const forbidden: CoreProblem = {
	type: 'urn:joos:problem:forbidden',
	title: 'Forbidden',
	status: 403,
	detail: 'The caller may not run this capability.',
	instance: '/joos/v1/capabilities/status/get/v1',
	code: 'joos.forbidden',
};

function api( overrides: Partial< AdminApi > = {} ): AdminApi {
	return {
		statusGetV1: async () => ( { core: { version: '0.1.0' } } ) as never,
		capabilityEffectiveV1: async () => ( {
			user: 7,
			capabilities: { read: 'role', manage_options: 'role' },
		} ),
		...overrides,
	};
}

function open( client: AdminApi ) {
	const registry = createRegistry();
	const store = createAdminStore( client );
	registry.register( store );

	return { registry, store };
}

test( 'nothing is asked of the site until a screen asks for it', () => {
	let calls = 0;
	const { registry, store } = open(
		api( {
			statusGetV1: async () => {
				calls += 1;
				return { core: { version: '0.1.0' } } as never;
			},
		} )
	);

	assert.equal( registry.select( store ).getCoreVersion().phase, 'idle' );
	assert.equal( calls, 0 );
} );

test( 'the version Core reports is loaded through the client and kept', async () => {
	const { registry, store } = open( api() );

	const version = await registry.resolveSelect( store ).getCoreVersion();

	assert.equal( version.phase, 'ready' );
	assert.equal( version.data, '0.1.0' );
	assert.equal( version.problem, null );
} );

test( 'what the caller may do is kept as the policies the site reported', async () => {
	const { registry, store } = open( api() );

	const effective = await registry.resolveSelect( store ).getEffective();

	assert.equal( effective.phase, 'ready' );
	assert.deepEqual( Object.keys( effective.data ?? {} ).sort(), [
		'manage_options',
		'read',
	] );
	assert.equal( registry.select( store ).mayUse( 'manage_options' ), true );
	assert.equal( registry.select( store ).mayUse( 'promote_users' ), false );
} );

test( 'before the answer arrives the caller may use nothing', () => {
	// Offering a control while the answer is still on its way would be offering what the
	// site may refuse: the cost of waiting is a screen that fills in, and no refusal.
	const { registry, store } = open( api() );

	assert.equal( registry.select( store ).mayUse( 'read' ), false );
} );

test( 'a refusal is kept as the problem Core answered, and nothing is loaded', async () => {
	const { registry, store } = open(
		api( {
			statusGetV1: async () => {
				throw new CoreError( forbidden, 403, 'req-3' );
			},
		} )
	);

	const version = await registry.resolveSelect( store ).getCoreVersion();

	assert.equal( version.phase, 'failed' );
	assert.equal( version.data, null );
	assert.equal( version.problem?.code, 'joos.forbidden' );
	assert.equal( version.problem?.requestId, 'req-3' );
} );

test( 'a failure of one read does not take the other with it', async () => {
	const { registry, store } = open(
		api( {
			capabilityEffectiveV1: async () => {
				throw new TypeError( 'Failed to fetch' );
			},
		} )
	);

	const effective = await registry.resolveSelect( store ).getEffective();
	const version = await registry.resolveSelect( store ).getCoreVersion();

	assert.equal( effective.phase, 'failed' );
	assert.equal( effective.problem?.code, 'unreachable' );
	assert.equal( version.phase, 'ready' );
	assert.equal( registry.select( store ).mayUse( 'read' ), false );
} );

test( 'a read is made once however many screens ask for it', async () => {
	let calls = 0;
	const { registry, store } = open(
		api( {
			capabilityEffectiveV1: async () => {
				calls += 1;
				return { user: 7, capabilities: { read: 'role' } };
			},
		} )
	);

	await registry.resolveSelect( store ).getEffective();
	await registry.resolveSelect( store ).getEffective();
	registry.select( store ).getEffective();

	assert.equal( calls, 1 );
} );
