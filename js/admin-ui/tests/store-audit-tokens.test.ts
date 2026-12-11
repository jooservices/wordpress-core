// @vitest-environment node

import { describe, expect, test, vi } from 'vitest';
import { createRegistry } from '@wordpress/data';
import { CoreError } from '@jooservices/core-client';
import { createAdminStore, type AdminApi } from '../store.ts';
import { api, forbidden, issued } from './support.tsx';

function open( client: AdminApi ) {
	const registry = createRegistry();
	const store = createAdminStore( client );
	registry.register( store );

	return { registry, store };
}

const token = ( id: number, revoked = false ) => ( {
	id,
	label: `Token ${ id }`,
	account_id: 7,
	capabilities: [ 'settings.get@v1' ],
	expires_at: null,
	last_used_at: null,
	created_at: '2026-12-10 09:00:00',
	revoked_at: revoked ? '2026-12-10 10:00:00' : null,
	revoked,
} );

const audit = ( id: number, capability = 'settings.get@v1' ) => ( {
	id,
	actor: 'cookie:7',
	capability,
	result: 'ok',
	request_id: `req-${ id }`,
	duration_ms: 12,
	context: { key: 'blogname' },
	created_at: '2026-12-10 09:00:00',
} );

describe( 'the tokens read', () => {
	test( 'walks every page, newest first, with the cursor each page answered', async () => {
		const asked: unknown[] = [];
		const pages = [
			{ items: [ token( 3 ), token( 2 ) ], next: 'c1' },
			{ items: [ token( 1, true ) ], next: null },
		];
		const { registry, store } = open(
			api( {
				tokenListV1: async ( input ) => {
					asked.push( input );

					return pages[ asked.length - 1 ] as never;
				},
			} )
		);

		const tokens = await registry.resolveSelect( store ).getTokens();

		expect( tokens.phase ).toBe( 'ready' );
		expect( tokens.data?.map( ( one ) => one.id ) ).toEqual( [ 3, 2, 1 ] );
		expect( tokens.data?.[ 2 ]?.revoked ).toBe( true );
		expect( asked ).toEqual( [
			{ pageSize: 100 },
			{ pageSize: 100, cursor: 'c1' },
		] );
	} );

	test( 'keeps a refusal as the problem Core answered', async () => {
		const { registry, store } = open(
			api( {
				tokenListV1: async () => {
					throw new CoreError( forbidden, 403, 'req-1' );
				},
			} )
		);

		const tokens = await registry.resolveSelect( store ).getTokens();

		expect( tokens.phase ).toBe( 'failed' );
		expect( tokens.problem?.code ).toBe( 'joos.forbidden' );
	} );
} );

describe( 'the capabilities a token may be scoped to', () => {
	test( 'are every registered capability, in key order', async () => {
		const { registry, store } = open(
			api( {
				capabilityListV1: async () =>
					( {
						items: [
							{ key: 'settings.get@v1' },
							{ key: 'audit.list@v1' },
						],
						next: null,
					} ) as never,
			} )
		);

		const keys = await registry.resolveSelect( store ).getCapabilities();

		expect( keys.phase ).toBe( 'ready' );
		expect( keys.data?.map( ( one ) => one.key ) ).toEqual( [
			'audit.list@v1',
			'settings.get@v1',
		] );
	} );

	test( 'are read a page at a time up to the last', async () => {
		const asked: unknown[] = [];
		const { registry, store } = open(
			api( {
				capabilityListV1: async ( input ) => {
					asked.push( input );

					return (
						asked.length === 1
							? { items: [ { key: 'a.get@v1' } ], next: 'c1' }
							: { items: [ { key: 'b.get@v1' } ], next: null }
					) as never;
				},
			} )
		);

		const keys = await registry.resolveSelect( store ).getCapabilities();

		expect( keys.data?.map( ( one ) => one.key ) ).toEqual( [
			'a.get@v1',
			'b.get@v1',
		] );
		expect( asked ).toEqual( [
			{ pageSize: 50 },
			{ pageSize: 50, cursor: 'c1' },
		] );
	} );
} );

describe( 'the audit trail', () => {
	test( 'loads the newest rows the first time a screen asks, with no filter', async () => {
		const asked: unknown[] = [];
		const { registry, store } = open(
			api( {
				auditListV1: async ( input ) => {
					asked.push( input );

					return {
						items: [ audit( 2 ), audit( 1 ) ],
						next: 'c1',
					} as never;
				},
			} )
		);

		const state = await registry.resolveSelect( store ).getAudit();

		expect( asked ).toEqual( [ { pageSize: 50 } ] );
		expect( state.phase ).toBe( 'ready' );
		expect( state.rows.map( ( row ) => row.id ) ).toEqual( [ 2, 1 ] );
		expect( state.next ).toBe( 'c1' );
	} );

	test( 'sends only the filters that hold something, trimmed, and keeps them', async () => {
		const asked: unknown[] = [];
		const { registry, store } = open(
			api( {
				auditListV1: async ( input ) => {
					asked.push( input );

					return { items: [], next: null } as never;
				},
			} )
		);
		await registry.resolveSelect( store ).getAudit();

		await registry.dispatch( store ).searchAudit( {
			actor: '  cookie:7 ',
			capability: '',
			request_id: ' req-9',
		} );

		expect( asked[ 1 ] ).toEqual( {
			pageSize: 50,
			actor: 'cookie:7',
			request_id: 'req-9',
		} );
		expect( registry.select( store ).getAudit().filters ).toEqual( {
			actor: 'cookie:7',
			request_id: 'req-9',
		} );
	} );

	test( 'the filters combine in one request', async () => {
		const asked: unknown[] = [];
		const { registry, store } = open(
			api( {
				auditListV1: async ( input ) => {
					asked.push( input );

					return { items: [], next: null } as never;
				},
			} )
		);

		await registry.dispatch( store ).searchAudit( {
			actor: 'cookie:7',
			capability: 'settings.set@v1',
			request_id: 'req-1',
		} );

		expect( asked ).toEqual( [
			{
				pageSize: 50,
				actor: 'cookie:7',
				capability: 'settings.set@v1',
				request_id: 'req-1',
			},
		] );
	} );

	test( 'loads the next page with the cursor it was given and appends it', async () => {
		const asked: unknown[] = [];
		const { registry, store } = open(
			api( {
				auditListV1: async ( input ) => {
					asked.push( input );

					return (
						asked.length === 1
							? { items: [ audit( 3 ), audit( 2 ) ], next: 'c1' }
							: { items: [ audit( 1 ) ], next: null }
					) as never;
				},
			} )
		);
		await registry.dispatch( store ).searchAudit( { actor: 'cookie:7' } );

		await registry.dispatch( store ).loadMoreAudit();

		expect( asked[ 1 ] ).toEqual( {
			pageSize: 50,
			actor: 'cookie:7',
			cursor: 'c1',
		} );
		const state = registry.select( store ).getAudit();
		expect( state.rows.map( ( row ) => row.id ) ).toEqual( [ 3, 2, 1 ] );
		expect( state.next ).toBeNull();
	} );

	test( 'asks for nothing more once the last page was read', async () => {
		let calls = 0;
		const { registry, store } = open(
			api( {
				auditListV1: async () => {
					calls += 1;

					return { items: [ audit( 1 ) ], next: null } as never;
				},
			} )
		);
		await registry.dispatch( store ).searchAudit( {} );

		await registry.dispatch( store ).loadMoreAudit();

		expect( calls ).toBe( 1 );
	} );

	test( 'a new search replaces the rows and a late answer to the old one is dropped', async () => {
		const releases: ( () => void )[] = [];
		const asked: unknown[] = [];
		const { registry, store } = open(
			api( {
				auditListV1: ( input ) =>
					new Promise( ( resolve ) => {
						asked.push( input.actor );
						releases.push( () =>
							resolve( {
								items: [
									audit( input.actor === 'old' ? 1 : 2 ),
								],
								next: null,
							} as never )
						);
					} ),
			} )
		);

		const first = registry
			.dispatch( store )
			.searchAudit( { actor: 'old' } );
		const second = registry
			.dispatch( store )
			.searchAudit( { actor: 'new' } );
		// Both requests are on their way before either is answered.
		await vi.waitFor( () => expect( releases ).toHaveLength( 2 ) );
		// The newer search answers first, then the older one arrives late.
		releases[ 1 ]?.();
		await second;
		releases[ 0 ]?.();
		await first;

		// Each request carried the filters of its own search, not of the latest one.
		expect( asked ).toEqual( [ 'old', 'new' ] );
		const state = registry.select( store ).getAudit();
		expect( state.rows.map( ( row ) => row.id ) ).toEqual( [ 2 ] );
		expect( state.filters ).toEqual( { actor: 'new' } );
	} );

	test( 'keeps the problem Core answered, and the rows already read, when a page is refused', async () => {
		let calls = 0;
		const { registry, store } = open(
			api( {
				auditListV1: async () => {
					calls += 1;

					if ( calls === 2 ) {
						throw new CoreError( forbidden, 403, 'req-4' );
					}

					return { items: [ audit( 1 ) ], next: 'c1' } as never;
				},
			} )
		);
		await registry.dispatch( store ).searchAudit( {} );

		await registry.dispatch( store ).loadMoreAudit();

		const state = registry.select( store ).getAudit();
		expect( state.phase ).toBe( 'failed' );
		expect( state.problem?.code ).toBe( 'joos.forbidden' );
		expect( state.rows.map( ( row ) => row.id ) ).toEqual( [ 1 ] );
	} );

	test( 'a refused first search leaves no rows and the problem', async () => {
		const { registry, store } = open(
			api( {
				auditListV1: async () => {
					throw new CoreError( forbidden, 403, null );
				},
			} )
		);

		await registry.dispatch( store ).searchAudit( {} );

		const state = registry.select( store ).getAudit();
		expect( state.phase ).toBe( 'failed' );
		expect( state.rows ).toEqual( [] );
		expect( state.problem?.code ).toBe( 'joos.forbidden' );
	} );

	test( 'a late answer to a page that was asked for before a new search is dropped', async () => {
		let release: () => void = () => undefined;
		let calls = 0;
		const { registry, store } = open(
			api( {
				auditListV1: ( input ) => {
					calls += 1;

					if ( calls === 2 ) {
						return new Promise( ( resolve ) => {
							release = () =>
								resolve( {
									items: [ audit( 5 ) ],
									next: null,
								} as never );
						} );
					}

					return Promise.resolve( {
						items: [ audit( input.actor === 'new' ? 9 : 1 ) ],
						next: 'c1',
					} as never );
				},
			} )
		);
		await registry.dispatch( store ).searchAudit( { actor: 'old' } );

		const more = registry.dispatch( store ).loadMoreAudit();
		await registry.dispatch( store ).searchAudit( { actor: 'new' } );
		release();
		await more;

		expect(
			registry
				.select( store )
				.getAudit()
				.rows.map( ( row ) => row.id )
		).toEqual( [ 9 ] );
	} );
} );

describe( 'a refusal that arrives late', () => {
	test( 'is dropped when a newer search has replaced the one it answers', async () => {
		let fail: () => void = () => undefined;
		let calls = 0;
		const { registry, store } = open(
			api( {
				auditListV1: () => {
					calls += 1;

					if ( calls === 1 ) {
						return new Promise( ( _resolve, reject ) => {
							fail = () =>
								reject( new CoreError( forbidden, 403, null ) );
						} );
					}

					return Promise.resolve( {
						items: [ audit( 7 ) ],
						next: null,
					} as never );
				},
			} )
		);

		const old = registry.dispatch( store ).searchAudit( { actor: 'old' } );
		await vi.waitFor( () => expect( calls ).toBe( 1 ) );
		await registry.dispatch( store ).searchAudit( { actor: 'new' } );
		fail();
		await old;

		const state = registry.select( store ).getAudit();
		expect( state.phase ).toBe( 'ready' );
		expect( state.problem ).toBeNull();
		expect( state.rows.map( ( row ) => row.id ) ).toEqual( [ 7 ] );
	} );
} );

describe( 'issuing and revoking a token', () => {
	test( 'issuing answers the value once, keeps it out of the store and reloads the list', async () => {
		let lists = 0;
		const { registry, store } = open(
			api( {
				tokenListV1: async () => {
					lists += 1;

					return { items: [ token( 9 ) ], next: null } as never;
				},
			} )
		);
		await registry.resolveSelect( store ).getTokens();

		const outcome = await registry.dispatch( store ).issueToken( {
			label: 'Build bot',
			capabilities: [ 'settings.get@v1' ],
		} );

		expect( outcome ).toEqual( { ok: true, data: issued } );
		expect( lists ).toBe( 2 );
		// The value was handed to the caller of the action and is nowhere in what the
		// screens read afterwards.
		expect(
			JSON.stringify( registry.select( store ).getTokens() )
		).not.toContain( issued.token );
	} );

	test( 'a refused issue is answered as the problem Core gave and the list is left alone', async () => {
		let lists = 0;
		const { registry, store } = open(
			api( {
				tokenListV1: async () => {
					lists += 1;

					return { items: [], next: null } as never;
				},
				tokenIssueV1: async () => {
					throw new CoreError( forbidden, 403, 'req-8' );
				},
			} )
		);
		await registry.resolveSelect( store ).getTokens();

		const outcome = await registry.dispatch( store ).issueToken( {
			label: 'x',
			capabilities: [ 'settings.get@v1' ],
		} );

		expect( outcome.ok ).toBe( false );
		expect( outcome.ok ? null : outcome.problem.code ).toBe(
			'joos.forbidden'
		);
		expect( lists ).toBe( 1 );
	} );

	test( 'revoking names the token by its identifier and reloads the list', async () => {
		const revoked: unknown[] = [];
		let lists = 0;
		const { registry, store } = open(
			api( {
				tokenListV1: async () => {
					lists += 1;

					return { items: [ token( 3 ) ], next: null } as never;
				},
				tokenRevokeV1: async ( input ) => {
					revoked.push( input );

					return { id: input.id, revoked: true };
				},
			} )
		);
		await registry.resolveSelect( store ).getTokens();

		const outcome = await registry.dispatch( store ).revokeToken( 3 );

		expect( outcome ).toEqual( {
			ok: true,
			data: { id: 3, revoked: true },
		} );
		expect( revoked ).toEqual( [ { id: 3 } ] );
		expect( lists ).toBe( 2 );
	} );

	test( 'a refused revocation is answered as the problem Core gave', async () => {
		const { registry, store } = open(
			api( {
				tokenRevokeV1: async () => {
					throw new CoreError( forbidden, 403, 'req-2' );
				},
			} )
		);

		const outcome = await registry.dispatch( store ).revokeToken( 3 );

		expect( outcome.ok ).toBe( false );
		expect( outcome.ok ? null : outcome.problem.requestId ).toBe( 'req-2' );
	} );
} );
