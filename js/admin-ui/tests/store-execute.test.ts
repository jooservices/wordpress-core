// @vitest-environment node

import { describe, expect, test } from 'vitest';
import { createRegistry } from '@wordpress/data';
import { CoreError, type CoreRequest } from '@jooservices/core-client';
import { createAdminStore, type AdminApi } from '../store.ts';
import { api, forbidden } from './support.tsx';

function open( client: AdminApi ) {
	const registry = createRegistry();
	const store = createAdminStore( client );
	registry.register( store );

	return registry.dispatch( store ) as unknown as {
		execute: (
			call: unknown
		) => Promise< import( '../store.ts' ).Execution >;
		findAuditRow: (
			id: string
		) => Promise< import( '../store.ts' ).Outcome< unknown > >;
	};
}

const answered =
	( status: number, requestId: string, etag?: string ) =>
	async ( _key: string, _input: unknown, request: CoreRequest ) => {
		Object.assign( request.meta ?? {}, {
			status,
			requestId,
			...( etag === undefined ? {} : { etag } ),
		} );

		return { ok: true };
	};

describe( 'running a capability', () => {
	test( 'AC1 reports what the answer carried: status, id and validator, with the measured duration', async () => {
		const run = open(
			api( { execute: answered( 200, 'req-9', '"v1"' ) } )
		);

		const result = await run.execute( {
			key: 'settings.get@v1',
			input: { key: 'blogname' },
		} );

		expect( result.status ).toBe( 200 );
		expect( result.requestId ).toBe( 'req-9' );
		expect( result.etag ).toBe( '"v1"' );
		expect( result.durationMs ).toBeGreaterThanOrEqual( 0 );
		expect( result.outcome ).toEqual( { ok: true, answer: { ok: true } } );
	} );

	test( 'an answer with no validator reports none, and one with no id reports none', async () => {
		const run = open(
			api( {
				execute: async () => ( { ok: true } ),
			} )
		);

		const result = await run.execute( { key: 'a@v1', input: {} } );

		expect( result.status ).toBeNull();
		expect( result.requestId ).toBeNull();
		expect( result.etag ).toBeNull();
	} );

	test( 'AC3 sends If-Match and Idempotency-Key when they are given, and neither when they are empty', async () => {
		const requests: CoreRequest[] = [];
		const run = open(
			api( {
				execute: async ( _key, _input, request ) => {
					requests.push( request );

					return {};
				},
			} )
		);

		await run.execute( {
			key: 'settings.set@v1',
			input: {},
			ifMatch: '"stale"',
			idempotencyKey: 'once',
		} );
		await run.execute( {
			key: 'settings.set@v1',
			input: {},
			ifMatch: '',
			idempotencyKey: '',
		} );

		expect( requests[ 0 ]?.ifMatch ).toBe( '"stale"' );
		expect( requests[ 0 ]?.idempotencyKey ).toBe( 'once' );
		expect( 'ifMatch' in ( requests[ 1 ] ?? {} ) ).toBe( false );
		expect( 'idempotencyKey' in ( requests[ 1 ] ?? {} ) ).toBe( false );
	} );

	test( 'AC2 a refusal is its problem document, with its status and the id Core gave it', async () => {
		const run = open(
			api( {
				execute: async () => {
					throw new CoreError(
						{
							...forbidden,
							status: 409,
							code: 'joos.precondition_failed',
							errors: [
								{
									path: '/key',
									code: 'invalid',
									message: 'No.',
								},
							],
						},
						409,
						'req-7'
					);
				},
			} )
		);

		const result = await run.execute( { key: 'a@v1', input: {} } );

		expect( result.status ).toBe( 409 );
		expect( result.requestId ).toBe( 'req-7' );
		expect( result.outcome.ok ).toBe( false );
		expect(
			result.outcome.ok === false ? result.outcome.problem.fields : null
		).toEqual( [ { path: '/key', message: 'No.' } ] );
	} );

	test( 'a failure that never reached Core has no status and no id', async () => {
		const run = open(
			api( {
				execute: async () => {
					throw new Error( 'offline' );
				},
			} )
		);

		const result = await run.execute( { key: 'a@v1', input: {} } );

		expect( result.status ).toBeNull();
		expect( result.requestId ).toBeNull();
		expect(
			result.outcome.ok === false ? result.outcome.problem.code : null
		).toBe( 'unreachable' );
	} );
} );

describe( 'what a write makes the screens read again', () => {
	const calls = () => {
		const asked: string[] = [];
		const client = api( {
			execute: async () => ( {} ),
			tokenListV1: async () => {
				asked.push( 'tokens' );

				return { items: [], next: null };
			},
			capabilityEffectiveV1: async () => {
				asked.push( 'effective' );

				return { user: 7, capabilities: { read: 'role' } };
			},
		} );

		return { asked, client };
	};

	test( 'a write that succeeded reads the tokens and the rights again', async () => {
		const { asked, client } = calls();

		await open( client ).execute( {
			key: 'token.revoke@v1',
			input: {},
			write: true,
		} );

		expect( asked.sort() ).toEqual( [ 'effective', 'tokens' ] );
	} );

	test( 'a read, and a write that was refused, read nothing again', async () => {
		const { asked, client } = calls();
		const refusing = {
			...client,
			execute: async () => {
				throw new CoreError( forbidden, 403, 'req-1' );
			},
		};

		await open( client ).execute( {
			key: 'status.get@v1',
			input: {},
			write: false,
		} );
		await open( refusing ).execute( {
			key: 'token.issue@v1',
			input: {},
			write: true,
		} );

		expect( asked ).toEqual( [] );
	} );

	test( 'a read that fails afterwards leaves the result of the call as it was', async () => {
		const client = api( {
			execute: async ( _key, _input, request ) => {
				Object.assign( request.meta ?? {}, {
					status: 200,
					requestId: 'req-3',
				} );

				return { revoked: true };
			},
			tokenListV1: async () => {
				throw new CoreError( forbidden, 403, 'req-2' );
			},
		} );

		const result = await open( client ).execute( {
			key: 'token.revoke@v1',
			input: {},
			write: true,
		} );

		expect( result.status ).toBe( 200 );
		expect( result.requestId ).toBe( 'req-3' );
		expect( result.outcome ).toEqual( {
			ok: true,
			answer: { revoked: true },
		} );
	} );
} );

describe( 'what the screens hold while a write refreshes it', () => {
	const registryWith = ( client: AdminApi ) => {
		const registry = createRegistry();
		const store = createAdminStore( client );
		registry.register( store );

		return { registry, store };
	};

	test( 'the rights are replaced by the new answer without ever being reported as loading, so the shell does not take the screen away', async () => {
		let granted = 'read';
		const { registry, store } = registryWith(
			api( {
				execute: async () => ( {} ),
				capabilityEffectiveV1: async () => ( {
					user: 7,
					capabilities: { [ granted ]: 'role' },
				} ),
			} )
		);
		await registry.resolveSelect( store ).getEffective();
		const phases: string[] = [];
		registry.subscribe( () => {
			phases.push( registry.select( store ).getEffective().phase );
		} );

		granted = 'manage_options';
		await (
			registry.dispatch( store ) as unknown as {
				execute: ( call: unknown ) => Promise< unknown >;
			}
		 ).execute( { key: 'capability.grant@v1', input: {}, write: true } );

		expect( phases.length ).toBeGreaterThan( 0 );
		expect( phases.every( ( phase ) => phase === 'ready' ) ).toBe( true );
		expect( registry.select( store ).getEffective().data ).toEqual( {
			manage_options: 'role',
		} );
	} );

	test( 'an answer that arrives after a newer read began does not replace what that one found', async () => {
		const finish: Array< ( items: unknown[] ) => void > = [];
		const { registry, store } = registryWith(
			api( {
				execute: async () => ( {} ),
				tokenListV1: () =>
					new Promise( ( resolve ) => {
						finish.push( ( items ) =>
							resolve( { items, next: null } as never )
						);
					} ),
			} )
		);
		const run = () =>
			(
				registry.dispatch( store ) as unknown as {
					execute: ( call: unknown ) => Promise< unknown >;
				}
			 ).execute( { key: 'token.issue@v1', input: {}, write: true } );

		const first = run();
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
		const second = run();
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

		// The later read answers first, then the earlier one arrives.
		finish[ 1 ]?.( [ { id: 2 } ] );
		await second;
		finish[ 0 ]?.( [ { id: 1 } ] );
		await first;

		expect( registry.select( store ).getTokens().data ).toEqual( [
			{ id: 2 },
		] );
	} );

	test.each( [ 'answers', 'is refused' ] )(
		'the first read of the tokens, when a newer one began before it %s, does not replace what the newer read found',
		async ( outcome ) => {
			const pending: Array< {
				resolve: ( items: unknown[] ) => void;
				reject: ( failure: unknown ) => void;
			} > = [];
			const { registry, store } = registryWith(
				api( {
					execute: async () => ( {} ),
					tokenListV1: () =>
						new Promise( ( resolve, reject ) => {
							pending.push( {
								resolve: ( items ) =>
									resolve( {
										items,
										next: null,
									} as never ),
								reject,
							} );
						} ),
				} )
			);

			// The screen asks for the tokens, and while that waits a write refreshes them.
			registry.select( store ).getTokens();
			await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
			const write = (
				registry.dispatch( store ) as unknown as {
					execute: ( call: unknown ) => Promise< unknown >;
				}
			 ).execute( { key: 'token.issue@v1', input: {}, write: true } );
			await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

			pending[ 1 ]?.resolve( [ { id: 2 } ] );
			await write;

			if ( outcome === 'answers' ) {
				pending[ 0 ]?.resolve( [ { id: 1 } ] );
			} else {
				pending[ 0 ]?.reject(
					new CoreError( forbidden, 403, 'req-1' )
				);
			}

			await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

			expect( registry.select( store ).getTokens().data ).toEqual( [
				{ id: 2 },
			] );
			expect( registry.select( store ).getTokens().phase ).toBe(
				'ready'
			);
		}
	);

	test( 'a refresh that fails leaves what was held', async () => {
		let fail = false;
		const { registry, store } = registryWith(
			api( {
				execute: async () => ( {} ),
				tokenListV1: async () => {
					if ( fail ) {
						throw new CoreError( forbidden, 403, 'req-1' );
					}

					return { items: [], next: null };
				},
			} )
		);
		await registry.resolveSelect( store ).getTokens();
		fail = true;

		await (
			registry.dispatch( store ) as unknown as {
				execute: ( call: unknown ) => Promise< unknown >;
			}
		 ).execute( { key: 'token.issue@v1', input: {}, write: true } );

		expect( registry.select( store ).getTokens().phase ).toBe( 'ready' );
	} );
} );

describe( 'the audit row of a call', () => {
	const row = ( requestId: string ) => ( {
		id: 1,
		actor: 'cookie:7',
		capability: 'settings.get@v1',
		result: 'ok',
		request_id: requestId,
		duration_ms: 12,
		context: null,
		created_at: '2026-12-17 09:00:00',
	} );

	test( 'AC4 is found by the request id of the answer, which the audit read is asked for', async () => {
		const asked: unknown[] = [];
		const run = open(
			api( {
				auditListV1: async ( input ) => {
					asked.push( input );

					return { items: [ row( 'req-9' ) ], next: null };
				},
			} )
		);

		const found = await run.findAuditRow( 'req-9' );

		expect( asked ).toEqual( [ { request_id: 'req-9', pageSize: 1 } ] );
		expect( found ).toEqual( { ok: true, data: row( 'req-9' ) } );
	} );

	test( "is not another request's row, whatever the trail returned", async () => {
		const run = open(
			api( {
				auditListV1: async () => ( {
					items: [ row( 'req-other' ) ],
					next: null,
				} ),
			} )
		);

		expect( await run.findAuditRow( 'req-9' ) ).toEqual( {
			ok: true,
			data: null,
		} );
	} );

	test( 'a refused lookup is its problem', async () => {
		const run = open(
			api( {
				auditListV1: async () => {
					throw new CoreError( forbidden, 403, 'req-1' );
				},
			} )
		);

		const found = await run.findAuditRow( 'req-9' );

		expect( found.ok ).toBe( false );
	} );
} );
