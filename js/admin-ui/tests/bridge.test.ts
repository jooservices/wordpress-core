import { describe, expect, test } from 'vitest';
import { sendIfAcceptable, verdictOf } from '../validation/bridge.ts';
import { compileJudge } from '../validation/validator.ts';

const judge = compileJudge(
	{
		type: 'object',
		properties: { slug: { type: 'string', minLength: 1 } },
		required: [ 'slug' ],
		additionalProperties: false,
	},
	false
);

describe( 'the bridge between a form and the server', () => {
	test( 'a payload the validator accepts is acceptable', () => {
		expect( verdictOf( judge, { slug: 'editor' } ) ).toEqual( {
			acceptable: true,
		} );
	} );

	test( 'a payload it refuses is not, and says where', () => {
		const verdict = verdictOf( judge, { slug: '' } );

		expect( verdict.acceptable ).toBe( false );
		expect(
			verdict.acceptable
				? []
				: verdict.violations.map( ( v ) => v.pointer )
		).toEqual( [ '/slug' ] );
	} );

	test( 'with no validator there is no verdict against a payload: the server decides', () => {
		expect( verdictOf( null, { anything: 1 } ) ).toEqual( {
			acceptable: true,
		} );
	} );

	test( 'AC2 a payload the bridge refuses is never sent', async () => {
		let calls = 0;
		const outcome = await sendIfAcceptable(
			judge,
			{ slug: 7 },
			async () => {
				calls += 1;

				return 'answer';
			}
		);

		expect( calls ).toBe( 0 );
		expect( outcome.sent ).toBe( false );
		expect(
			outcome.sent ? [] : outcome.violations.map( ( v ) => v.pointer )
		).toEqual( [ '/slug' ] );
	} );

	test( 'a payload the bridge accepts is sent once and its answer is returned', async () => {
		let calls = 0;
		const outcome = await sendIfAcceptable(
			judge,
			{ slug: 'editor' },
			async () => {
				calls += 1;

				return 'answer';
			}
		);

		expect( calls ).toBe( 1 );
		expect( outcome ).toEqual( { sent: true, answer: 'answer' } );
	} );

	test( 'without a validator the payload is sent', async () => {
		const outcome = await sendIfAcceptable(
			null,
			{ slug: 7 },
			async () => 1
		);

		expect( outcome ).toEqual( { sent: true, answer: 1 } );
	} );
} );
