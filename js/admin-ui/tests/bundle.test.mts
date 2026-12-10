/**
 * The check that keeps WordPress's own JavaScript out of Core's bundle.
 *
 * A gate that cannot see the failure it is named for is worse than none, so these tests
 * hand it a bundle that does contain the source of a `@wordpress` package and a manifest
 * that forgets a dependency, and require it to say so. The real bundle is read by
 * tools/check-admin-bundle, which uses exactly this function.
 */

import { expect, test } from 'vitest';
import assert from 'node:assert/strict';
import { bundleViolations, dependenciesOf } from '../bundle.mts';

const manifest = `<?php return array(
	'dependencies' => array(
		'react-jsx-runtime',
		'wp-components',
		'wp-data',
		'wp-element',
		'wp-i18n'
	),
	'version' => '00281e3e02a0639b5ae9'
);`;

const clean = {
	modules: [
		{
			name: './js/admin-ui/index.tsx + 15 modules',
			modules: [ { name: './js/admin-ui/store.ts' } ],
		},
		{ name: 'external ["wp","components"]' },
		{ name: './clients/typescript/dist/index.js' },
	],
};

test( 'the dependencies of a manifest are the handles it names', () => {
	assert.deepEqual( dependenciesOf( manifest ), [
		'react-jsx-runtime',
		'wp-components',
		'wp-data',
		'wp-element',
		'wp-i18n',
	] );
} );

test( 'a manifest with no dependency list names none', () => {
	assert.deepEqual( dependenciesOf( '<?php return array();' ), [] );
} );

test( 'a bundle that keeps WordPress external and names its handles has no violation', () => {
	assert.deepEqual( bundleViolations( clean, manifest ), [] );
} );

test( 'the source of a `@wordpress` package inside the bundle is a violation, wherever it sits', () => {
	const bundled = {
		modules: [
			...clean.modules,
			{
				name: './js/admin-ui/index.tsx + 3 modules',
				modules: [
					{
						name: './node_modules/@wordpress/components/build-module/notice/index.js',
					},
				],
			},
		],
	};

	const violations = bundleViolations( bundled, manifest );

	assert.equal( violations.length, 1 );
	assert.match( violations[ 0 ] ?? '', /@wordpress\/components/ );
} );

test( 'React inside the bundle is a violation too, because WordPress already loads it', () => {
	const violations = bundleViolations(
		{
			modules: [
				{ name: './node_modules/react/cjs/react.production.js' },
			],
		},
		manifest
	);

	assert.equal( violations.length, 1 );
} );

test( 'a manifest that does not name wp-components and wp-data is a violation for each', () => {
	const forgetful = manifest
		.replace( "'wp-components',", '' )
		.replace( "'wp-data',", '' );

	const violations = bundleViolations( clean, forgetful );

	assert.equal( violations.length, 2 );
	assert.match( violations.join( ' ' ), /wp-components/ );
	assert.match( violations.join( ' ' ), /wp-data/ );
} );

test( 'statistics that hold no modules are refused rather than passed', () => {
	// An empty list would make every package look absent, which is the green a broken
	// build would give.
	for ( const stats of [ {}, { modules: [] }, null, 'text' ] ) {
		const violations = bundleViolations( stats, manifest );

		assert.equal( violations.length, 1, JSON.stringify( stats ) );
		assert.match( violations[ 0 ] ?? '', /no modules/ );
	}
} );

test( 'a module the statistics give no name is skipped and the rest are still judged', () => {
	const violations = bundleViolations(
		{
			modules: [
				{ name: 7 },
				{},
				{
					name: './node_modules/@wordpress/data/build-module/index.js',
				},
			],
		},
		manifest
	);

	expect( violations ).toHaveLength( 1 );
	expect( violations[ 0 ] ).toMatch( /@wordpress\/data/ );
} );
