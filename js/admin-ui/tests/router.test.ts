/**
 * Which screen the address asks for, and whether this caller may have it.
 *
 * The menu already refused everyone who may not read the installation, so what is left
 * for the router is the finer question: a screen that needs a right the caller lacks is
 * neither linked nor reachable by typing its address. A control the caller cannot use
 * would be a request that fails, and the framework's promise is that it is not offered.
 *
 * A screen names the policy its data needs, the same WordPress capability the contract
 * of the operation behind it requires, so the screen and the API cannot disagree about
 * who may see what.
 */

import { test } from 'vitest';
import assert from 'node:assert/strict';
import { resolveScreen, visibleScreens, type Screen } from '../router.ts';

const screens: readonly Screen[] = [
	{ id: 'overview', title: 'Overview', requires: null },
	{ id: 'audit', title: 'Audit', requires: 'manage_options' },
	{ id: 'tokens', title: 'Tokens', requires: 'promote_users' },
];

const everything = () => true;

test( 'an empty address opens the first screen', () => {
	assert.equal( resolveScreen( '', screens, everything ).id, 'overview' );
	assert.equal( resolveScreen( '#', screens, everything ).id, 'overview' );
} );

test( 'an address names a screen with or without the hash', () => {
	assert.equal( resolveScreen( '#/audit', screens, everything ).id, 'audit' );
	assert.equal( resolveScreen( '/audit', screens, everything ).id, 'audit' );
	assert.equal( resolveScreen( '#audit', screens, everything ).id, 'audit' );
} );

test( 'an address that names nothing falls back to the first screen', () => {
	assert.equal(
		resolveScreen( '#/nowhere', screens, everything ).id,
		'overview'
	);
} );

test( 'a screen the caller may not use is not opened by typing its address', () => {
	const mayUse = ( policy: string ) => policy !== 'manage_options';

	assert.equal( resolveScreen( '#/audit', screens, mayUse ).id, 'overview' );
} );

test( 'a screen that needs nothing is always visible, and the rest follow the right they need', () => {
	const mayUse = ( policy: string ) => policy === 'promote_users';

	assert.deepEqual(
		visibleScreens( screens, mayUse ).map( ( screen ) => screen.id ),
		[ 'overview', 'tokens' ]
	);
} );

test( 'a caller who may use nothing still gets the screen that needs nothing', () => {
	assert.deepEqual(
		visibleScreens( screens, () => false ).map( ( screen ) => screen.id ),
		[ 'overview' ]
	);
	assert.equal(
		resolveScreen( '#/tokens', screens, () => false ).id,
		'overview'
	);
} );

test( 'an application with no screen that needs nothing is a fault of the application', () => {
	const onlyGuarded: readonly Screen[] = [
		{ id: 'audit', title: 'Audit', requires: 'manage_options' },
	];

	assert.throws(
		() => resolveScreen( '#/audit', onlyGuarded, () => false ),
		/needs nothing/
	);
} );
