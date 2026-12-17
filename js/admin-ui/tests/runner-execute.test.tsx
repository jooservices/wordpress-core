// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { CoreError, type CoreRequest } from '@jooservices/core-client';
import { App } from '../components/App.tsx';
import { RunnerScreen } from '../components/RunnerScreen.tsx';
import { choose, click, type, type Drawn } from './render.tsx';
import { api, drawWithStore, forbidden } from './support.tsx';

const registered = [
	{
		key: 'settings.get@v1',
		side_effect: 'pure',
		policy: 'manage_options',
		paginated: false,
		input_schema: {
			type: 'object',
			properties: { key: { type: 'string', minLength: 1 } },
			required: [ 'key' ],
			additionalProperties: false,
		},
	},
	{
		key: 'settings.set@v1',
		side_effect: 'local_write',
		policy: 'manage_options',
		paginated: false,
		input_schema: {
			type: 'object',
			properties: {
				key: { type: 'string', minLength: 1 },
				tags: { type: 'array', items: { type: 'string' } },
				extra: {
					type: 'object',
					additionalProperties: { type: 'boolean' },
				},
			},
			required: [ 'key' ],
			additionalProperties: false,
		},
	},
];

interface Run {
	key: string;
	input: unknown;
	request: CoreRequest;
}

/**
 * A client whose capability calls are answered by `answer`, recording each, with the audit
 * trail returning `rows`.
 * @param runs
 * @param answer
 * @param rows
 */
function client(
	runs: Run[],
	answer: ( run: Run ) => Promise< unknown >,
	rows: unknown[] = []
) {
	return api( {
		capabilityListV1: async () =>
			( { items: registered, next: null } ) as never,
		auditListV1: async () => ( { items: rows, next: null } ) as never,
		execute: async ( key, input, request ) => {
			const run = { key, input, request };
			runs.push( run );

			return answer( run );
		},
	} );
}

const read = ( request: CoreRequest ) => {
	Object.assign( request.meta ?? {}, {
		status: 200,
		requestId: 'req-42',
		etag: '"rev-3"',
	} );

	return { key: 'blogname', value: 'JOOcore' };
};

const text = ( page: HTMLElement, selector: string ) =>
	page.querySelector( selector )?.textContent ?? null;
const run = ( page: HTMLElement ) =>
	[ ...page.querySelectorAll( 'button' ) ].find(
		( one ) => one.textContent === 'Execute'
	) as HTMLButtonElement;
/**
 * Runs a write: asks, then confirms the question it is asked.
 * @param page
 */
const confirmed = async ( page: HTMLElement ) => {
	await click( button( page, 'Execute…' ) );
	await click(
		[ ...page.querySelectorAll( '.joos-core-confirm button' ) ].find(
			( one ) => one.textContent?.startsWith( 'Run ' )
		) ?? null
	);
};
const button = ( page: HTMLElement, label: string ) =>
	[ ...page.querySelectorAll( 'button' ) ].find(
		( one ) => one.textContent === label
	) as HTMLButtonElement;

describe( 'executing from the runner', () => {
	let drawn: Drawn | null = null;

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	test( 'AC1 a read shows its status, duration, answer and the audit row found by its request id', async () => {
		const runs: Run[] = [];
		const row = {
			id: 5,
			actor: 'cookie:7',
			capability: 'settings.get@v1',
			result: 'ok',
			request_id: 'req-42',
			duration_ms: 9,
			context: null,
			created_at: '2026-12-17 09:00:00',
		};
		drawn = await drawWithStore(
			client( runs, async ( one ) => read( one.request ), [ row ] ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.get@v1'
		);
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );

		expect( runs.map( ( one ) => one.key ) ).toEqual( [
			'settings.get@v1',
		] );
		expect( runs[ 0 ]?.input ).toEqual( { key: 'blogname' } );
		expect( text( page, '.joos-core-result__status' ) ).toBe( '200' );
		expect( text( page, '.joos-core-result__duration' ) ).toMatch(
			/^\d+ ms$/
		);
		expect( text( page, '.joos-core-result__request' ) ).toBe( 'req-42' );
		expect( text( page, '.joos-core-result__etag' ) ).toBe( '"rev-3"' );
		expect( text( page, '.joos-core-answer' ) ).toContain(
			'"value": "JOOcore"'
		);
		expect( text( page, '.joos-core-audit-row' ) ).toContain( 'cookie:7' );
		expect( text( page, '.joos-core-audit-row' ) ).toContain( 'req-42' );
	} );

	test( 'says when the call left no audit row', async () => {
		drawn = await drawWithStore(
			client( [], async ( one ) => read( one.request ), [] ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.get@v1'
		);
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );

		expect( text( page, '.joos-core-audit-row' ) ).toContain(
			'This call left no audit row.'
		);
	} );

	test( 'says why the audit row could not be read', async () => {
		const failing = client( [], async ( one ) => read( one.request ) );
		failing.auditListV1 = async () => {
			throw new CoreError( forbidden, 403, 'req-1' );
		};
		drawn = await drawWithStore( failing, <RunnerScreen /> );
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.get@v1'
		);
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );

		expect( text( page, '.joos-core-audit-row' ) ).toContain(
			'joos.forbidden'
		);
	} );

	test( 'AC2 a refusal is shown as its problem document with each field error against the control it names', async () => {
		drawn = await drawWithStore(
			client( [], async () => {
				throw new CoreError(
					{
						...forbidden,
						status: 422,
						title: 'Validation failed',
						code: 'joos.validation_failed',
						errors: [
							{
								path: '/key',
								code: 'invalid',
								message: 'The key is not allowed.',
							},
							{
								path: '/tags/1',
								code: 'invalid',
								message: 'No such tag.',
							},
							{
								path: '/extra/flag',
								code: 'invalid',
								message: 'Not a flag.',
							},
						],
					},
					422,
					'req-77'
				);
			} ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.set@v1'
		);
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( button( page, 'Add item' ) );
		await click( button( page, 'Add item' ) );
		await click( button( page, 'Add entry' ) );

		const fields = page.querySelectorAll( 'input' );

		await type( fields[ 1 ] as HTMLInputElement, 'a' );
		await type( fields[ 2 ] as HTMLInputElement, 'b' );
		await type( fields[ 3 ] as HTMLInputElement, 'flag' );
		await choose(
			page.querySelector(
				'select:has(option[value="true"])'
			) as HTMLSelectElement,
			'true'
		);
		await confirmed( page );

		expect( text( page, '.joos-core-problem' ) ).toContain(
			'Validation failed'
		);
		expect( text( page, '.joos-core-problem' ) ).toContain(
			'joos.validation_failed'
		);
		expect( text( page, '.joos-core-result__status' ) ).toBe( '422' );
		expect( text( page, '.joos-core-result__request' ) ).toBe( 'req-77' );

		// Each message sits beside the control its pointer names.
		const groups = [ ...page.querySelectorAll( 'fieldset' ) ];
		const inside = ( legend: string ) =>
			groups.find(
				( one ) => one.querySelector( 'legend' )?.textContent === legend
			);

		expect(
			page.querySelectorAll( '.joos-core-field-error' )
		).toHaveLength( 3 );
		expect( inside( 'tags' )?.textContent ).toContain( 'No such tag.' );
		expect( inside( 'tags' )?.textContent ).not.toContain( 'Not a flag.' );
		expect( inside( 'extra' )?.textContent ).toContain( 'Not a flag.' );
		expect( inside( 'extra' )?.textContent ).not.toContain(
			'The key is not allowed.'
		);
		expect(
			[ ...page.querySelectorAll( '.joos-core-field-error' ) ].map(
				( one ) => one.textContent
			)
		).toEqual( [
			'The key is not allowed.',
			'No such tag.',
			'Not a flag.',
		] );
	} );

	test( 'the messages of a refusal go away when the payload changes', async () => {
		drawn = await drawWithStore(
			client( [], async () => {
				throw new CoreError(
					{
						...forbidden,
						status: 422,
						errors: [
							{
								path: '/key',
								code: 'invalid',
								message: 'Not that key.',
							},
						],
					},
					422,
					'req-1'
				);
			} ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.get@v1'
		);
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );
		expect(
			page.querySelectorAll( '.joos-core-field-error' )
		).toHaveLength( 1 );

		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogdescription'
		);
		expect(
			page.querySelectorAll( '.joos-core-field-error' )
		).toHaveLength( 0 );
	} );

	test( 'a payload the validator refuses is never sent, and its places are shown against the controls once a call is tried', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore(
			client( runs, async ( one ) => read( one.request ) ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.get@v1'
		);
		expect(
			page.querySelectorAll( '.joos-core-field-error' )
		).toHaveLength( 0 );
		await click( run( page ) );

		expect( runs ).toHaveLength( 0 );
		expect( page.querySelector( '.joos-core-result' ) ).toBeNull();
		expect(
			page.querySelectorAll( '.joos-core-field-error' ).length
		).toBeGreaterThan( 0 );
	} );

	test( 'AC3 sends the validator a read reported and an idempotency key, and shows what was sent', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore(
			client( runs, async ( one ) =>
				one.key === 'settings.get@v1'
					? read( one.request )
					: { stored: true }
			),
			<RunnerScreen />
		);
		const page = drawn.container;
		const picker = page.querySelector( 'select' ) as HTMLSelectElement;

		await choose( picker, 'settings.set@v1' );
		expect( text( page, '.joos-core-no-validator' ) ).toBe(
			'No validator from a read yet.'
		);

		await choose( picker, 'settings.get@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );

		await choose( picker, 'settings.set@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( button( page, 'Use the validator of the last call' ) );
		await click( button( page, 'Generate a key' ) );
		await confirmed( page );

		const write = runs.find( ( one ) => one.key === 'settings.set@v1' );

		expect( write?.request.ifMatch ).toBe( '"rev-3"' );
		expect( write?.request.idempotencyKey ).toMatch( /^[0-9a-f-]{36}$/ );
		expect(
			page.querySelector( '.joos-core-result' )?.textContent
		).toContain( 'If-Match' );
		expect(
			page.querySelector( '.joos-core-result' )?.textContent
		).toContain( write?.request.idempotencyKey ?? '?' );
	} );

	test( 'AC3 a stale validator is answered 409 and that is what is shown', async () => {
		drawn = await drawWithStore(
			client( [], async () => {
				throw new CoreError(
					{
						...forbidden,
						status: 409,
						title: 'Precondition failed',
						code: 'joos.precondition_failed',
					},
					409,
					'req-9'
				);
			} ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.set@v1'
		);
		const inputs = page.querySelectorAll( 'input' );
		await type( inputs[ 0 ] as HTMLInputElement, 'blogname' );
		await type(
			[ ...inputs ].find( ( one ) =>
				one.closest( '.joos-core-request-headers' )
			) as HTMLInputElement,
			'"stale"'
		);
		await confirmed( page );

		expect( text( page, '.joos-core-result__status' ) ).toBe( '409' );
		expect( text( page, '.joos-core-problem' ) ).toContain(
			'joos.precondition_failed'
		);
		expect(
			page.querySelector( '.joos-core-result' )?.textContent
		).toContain( '"stale"' );
	} );

	test( 'AC4 the request id shown is the one the answer carried, and it is what the audit read is asked for', async () => {
		const asked: unknown[] = [];
		const withAudit = client( [], async ( one ) => read( one.request ) );
		withAudit.auditListV1 = async ( input ) => {
			asked.push( input );

			return { items: [], next: null };
		};
		drawn = await drawWithStore( withAudit, <RunnerScreen /> );
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.get@v1'
		);
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );

		expect( text( page, '.joos-core-result__request' ) ).toBe( 'req-42' );
		expect( asked ).toEqual( [ { request_id: 'req-42', pageSize: 1 } ] );
	} );

	test( 'a failure that never reached Core is shown with no status and no audit row', async () => {
		drawn = await drawWithStore(
			client( [], async () => {
				throw new Error( 'offline' );
			} ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.get@v1'
		);
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );

		expect( text( page, '.joos-core-result__status' ) ).toBe( 'No answer' );
		expect( page.querySelector( '.joos-core-audit-row' ) ).toBeNull();
		expect( text( page, '.joos-core-problem' ) ).toContain(
			'Core could not be reached'
		);
	} );

	test( 'a result is replaced by the next one, and the answer of a read without an id has no audit row to look for', async () => {
		let calls = 0;
		drawn = await drawWithStore(
			client( [], async () => {
				calls += 1;

				return { call: calls };
			} ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.get@v1'
		);
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );
		await click( run( page ) );

		expect( text( page, '.joos-core-answer' ) ).toContain( '"call": 2' );
		expect( text( page, '.joos-core-result__request' ) ).toBeNull();
		expect( page.querySelector( '.joos-core-audit-row' ) ).toBeNull();
	} );

	test( 'an audit row that arrives after the screen was left is ignored', async () => {
		let release: ( rows: unknown[] ) => void = () => undefined;
		const slow = client( [], async ( one ) => read( one.request ) );
		slow.auditListV1 = () =>
			new Promise( ( resolve ) => {
				release = ( items ) =>
					resolve( { items, next: null } as never );
			} );
		drawn = await drawWithStore( slow, <RunnerScreen /> );
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.get@v1'
		);
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );
		expect( page.querySelector( '.joos-core-audit-row' ) ).not.toBeNull();

		await drawn.unmount();
		release( [] );
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
		drawn = null;

		expect( document.querySelector( '.joos-core-audit-row' ) ).toBeNull();
	} );

	test( 'generates an idempotency key where crypto.randomUUID does not exist, with the two fields of a version 4 UUID', async () => {
		const original = globalThis.crypto.randomUUID;
		Object.defineProperty( globalThis.crypto, 'randomUUID', {
			value: undefined,
			configurable: true,
		} );

		try {
			drawn = await drawWithStore(
				client( [], async () => ( {} ) ),
				<RunnerScreen />
			);
			const page = drawn.container;

			await choose(
				page.querySelector( 'select' ) as HTMLSelectElement,
				'settings.set@v1'
			);
			await click( button( page, 'Generate a key' ) );
			const generated = (
				page.querySelectorAll(
					'.joos-core-request-headers input'
				)[ 1 ] as HTMLInputElement
			 ).value;

			expect( generated ).toMatch(
				/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/
			);
		} finally {
			Object.defineProperty( globalThis.crypto, 'randomUUID', {
				value: original,
				configurable: true,
			} );
		}
	} );

	test( 'a call that reports no validator keeps the one a later call reported, whichever finishes last', async () => {
		let releaseSlow: () => void = () => undefined;
		const runs: Run[] = [];
		drawn = await drawWithStore(
			client( runs, async ( one ) => {
				if ( one.key === 'settings.set@v1' ) {
					await new Promise< void >( ( resolve ) => {
						releaseSlow = resolve;
					} );

					return { stored: true };
				}

				return read( one.request );
			} ),
			<RunnerScreen />
		);
		const page = drawn.container;
		const picker = page.querySelector( 'select' ) as HTMLSelectElement;

		// A write starts first, with no validator held yet, and does not finish.
		await choose( picker, 'settings.set@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );

		// A read starts and finishes while it waits, and reports a validator.
		await choose( picker, 'settings.get@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( run( page ) );
		expect( text( page, '.joos-core-result__etag' ) ).toBe( '"rev-3"' );

		// The write finishes now, reporting none. The validator the read reported stays.
		releaseSlow();
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
		await choose( picker, 'settings.set@v1' );

		expect( page.querySelector( '.joos-core-no-validator' ) ).toBeNull();
		expect(
			button( page, 'Use the validator of the last call' )
		).toBeDefined();
	} );

	test( 'running a write inside the application does not take the screen away: the form and the result are still there', async () => {
		window.location.hash = '#/runner';
		drawn = await drawWithStore(
			client( [], async () => ( { stored: true } ) ),
			<App />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.set@v1'
		);
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await confirmed( page );

		expect(
			( page.querySelector( 'select' ) as HTMLSelectElement ).value
		).toBe( 'settings.set@v1' );
		expect(
			( page.querySelector( 'input' ) as HTMLInputElement ).value
		).toBe( 'blogname' );
		expect( text( page, '.joos-core-answer' ) ).toContain(
			'"stored": true'
		);

		window.location.hash = '';
	} );
} );
