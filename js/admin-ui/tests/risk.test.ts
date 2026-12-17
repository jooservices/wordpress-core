import { describe, expect, test } from 'vitest';
import { riskOf, takesDryRun, withDryRun, withoutDryRun } from '../risk.ts';
import type { CapabilityRow } from '../store.ts';

const row = ( sideEffect: string, schema: unknown ) =>
	( {
		key: 'a.b@v1',
		side_effect: sideEffect,
		input_schema: schema,
	} ) as unknown as CapabilityRow;

describe( 'what running a capability does', () => {
	test( 'a pure capability is a read and anything else is a write', () => {
		expect( riskOf( row( 'pure', true ) ).write ).toBe( false );
		expect( riskOf( row( 'local_write', true ) ).write ).toBe( true );
		expect( riskOf( row( 'external', true ) ).write ).toBe( true );
		expect( riskOf( row( 'mixed', true ) ).write ).toBe( true );
	} );

	test( 'says what the call changes from the side-effect class it declares', () => {
		expect( riskOf( row( 'local_write', true ) ).effect ).toBe(
			'It changes data on this site.'
		);
		expect( riskOf( row( 'external', true ) ).effect ).toBe(
			'It has an effect outside this site, which cannot be undone from here.'
		);
		expect( riskOf( row( 'mixed', true ) ).effect ).toBe(
			'It changes data on this site and has an effect outside it, which cannot be undone from here.'
		);
	} );

	test( 'a capability takes a dry run when its input has a boolean dry_run', () => {
		const withFlag = {
			type: 'object',
			properties: { dry_run: { type: 'boolean' } },
		};

		expect( takesDryRun( withFlag ) ).toBe( true );
		expect( riskOf( row( 'local_write', withFlag ) ).dryRun ).toBe( true );
		expect(
			takesDryRun( {
				type: 'object',
				properties: { dry_run: { type: 'string' } },
			} )
		).toBe( false );
		expect(
			takesDryRun( { type: 'object', properties: { dry_run: true } } )
		).toBe( false );
		expect( takesDryRun( { type: 'object', properties: {} } ) ).toBe(
			false
		);
		expect( takesDryRun( { type: 'object' } ) ).toBe( false );
		expect( takesDryRun( { type: 'object', properties: null } ) ).toBe(
			false
		);
		expect( takesDryRun( true ) ).toBe( false );
	} );

	test( 'the form is offered the input without dry_run, which is no longer required', () => {
		const schema = {
			type: 'object',
			properties: {
				group: { type: 'string' },
				dry_run: { type: 'boolean' },
			},
			required: [ 'group', 'dry_run' ],
		};

		expect( withoutDryRun( schema ) ).toEqual( {
			type: 'object',
			properties: { group: { type: 'string' } },
			required: [ 'group' ],
		} );
	} );

	test( 'an input that takes no dry run is left as it is, and a required list that is not a list becomes empty', () => {
		const plain = { type: 'object', properties: { a: { type: 'string' } } };

		expect( withoutDryRun( plain ) ).toBe( plain );
		expect( withoutDryRun( true ) ).toBe( true );
		expect(
			withoutDryRun( {
				type: 'object',
				properties: { dry_run: { type: 'boolean' } },
				required: 'dry_run',
			} )
		).toEqual( { type: 'object', properties: {}, required: [] } );
	} );

	test( 'dry_run is set on what the form holds, and a form that holds no object holds an empty one', () => {
		expect( withDryRun( { group: 'g' }, true ) ).toEqual( {
			group: 'g',
			dry_run: true,
		} );
		expect( withDryRun( { group: 'g', dry_run: true }, false ) ).toEqual( {
			group: 'g',
			dry_run: false,
		} );
		expect( withDryRun( null, false ) ).toEqual( { dry_run: false } );
		expect( withDryRun( [ 1 ], true ) ).toEqual( { dry_run: true } );
	} );
} );
