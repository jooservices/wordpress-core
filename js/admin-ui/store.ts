/**
 * What the application knows about the site, in one store the screens read.
 *
 * Everything in it arrives through the generated client, so the shape of a value is the
 * shape the contract declares and a change to the API is a type error here before it is a
 * blank screen there. A read is made the first time a screen selects it, and only once;
 * a refusal is kept as the problem document Core answered, and the screen shows that.
 */

import { createReduxStore } from '@wordpress/data';
import type {
	AuditListV1Output,
	CapabilityListV1Output,
	CoreClient,
	CoreRequest,
	CoreResponseMeta,
	ModuleListV1Output,
	StatusGetV1Output,
	TokenIssueV1Input,
	TokenIssueV1Output,
	TokenListV1Output,
	TokenRevokeV1Output,
} from '@jooservices/core-client';
import type { Execute } from './execute.ts';
import { describeProblem, type ProblemView } from './problem.ts';

/** The name the store is registered under. */
export const STORE_NAME = 'joos/core-admin';

/** The calls the application makes, so a test can hand in answers and refusals. */
export type AdminApi = Pick<
	CoreClient,
	| 'statusGetV1'
	| 'capabilityEffectiveV1'
	| 'moduleListV1'
	| 'auditListV1'
	| 'tokenListV1'
	| 'capabilityListV1'
	| 'tokenIssueV1'
	| 'tokenRevokeV1'
> & {
	/** Runs any capability by its key, which is what the Runner does. */
	readonly execute: Execute;
};

/** One module as the lifecycle recorded it. */
export type ModuleRow = ModuleListV1Output[ 'items' ][ number ];

/** One token as the list answers it, which never carries the token or its hash. */
export type TokenRow = TokenListV1Output[ 'items' ][ number ];

/** One row of the audit trail. */
export type AuditRow = AuditListV1Output[ 'items' ][ number ];

/** One registered capability as the list answers it, with the schema of its input. */
export type CapabilityRow = CapabilityListV1Output[ 'items' ][ number ];

/** What the Runner asks of one call: the capability, its input and what rides beside it. */
export interface ExecuteRequest {
	readonly key: string;
	readonly input: unknown;
	/** The validator a conditional write is for, as a read reported it. */
	readonly ifMatch?: string;
	/** The key that makes a retry of the write recognisable. */
	readonly idempotencyKey?: string;
	/**
	 * Whether the capability changes something. What it changed may be what a screen holds,
	 * so a write that succeeded makes the screens read it again.
	 */
	readonly write?: boolean;
}

/**
 * What one call came to: what the site answered, how long it took, and the id the answer
 * carried, which is the one the audit row of the call is found by.
 */
export interface Execution {
	readonly key: string;
	readonly status: number | null;
	readonly durationMs: number;
	readonly requestId: string | null;
	readonly etag: string | null;
	readonly outcome:
		| { readonly ok: true; readonly answer: unknown }
		| { readonly ok: false; readonly problem: ProblemView };
}

/** What narrows the trail: each member that holds something, and nothing else. */
export interface AuditFilters {
	readonly actor?: string;
	readonly capability?: string;
	readonly request_id?: string;
}

/** How many rows of a list one request asks for: the most those capabilities answer. */
const LIST_PAGE = 100;

/** How many audit rows one request asks for: a screenful, with more on request. */
const AUDIT_PAGE = 50;

/** How many capabilities one request asks for: the most that capability answers. */
const CAPABILITY_PAGE = 50;

/** Where one read stands. */
export interface Loadable< T > {
	readonly phase: 'idle' | 'loading' | 'ready' | 'failed';
	readonly data: T | null;
	readonly problem: ProblemView | null;
}

/** The policies the caller holds, each with where it comes from, as the site reported. */
export type Effective = Readonly< Record< string, unknown > >;

/**
 * The audit trail as a screen shows it: the rows read so far for the filters in force,
 * where the next page starts, and how the last request ended. The rows stay when a later
 * page is refused, so what was read is not lost to what could not be.
 */
export interface AuditState {
	readonly phase: 'idle' | 'loading' | 'ready' | 'failed';
	readonly filters: AuditFilters;
	readonly rows: readonly AuditRow[];
	readonly next: string | null;
	readonly problem: ProblemView | null;
	/** Counts the searches, so an answer to an earlier one is known to be late. */
	readonly generation: number;
}

/**
 * How an action that changes something ended: what Core answered, or the problem it gave.
 * It is returned and not stored, so a token value reaches the one caller that asked for it.
 */
export type Outcome< T > =
	| { readonly ok: true; readonly data: T }
	| { readonly ok: false; readonly problem: ProblemView };

interface State {
	readonly status: Loadable< StatusGetV1Output >;
	readonly effective: Loadable< Effective >;
	readonly modules: Loadable< readonly ModuleRow[] >;
	readonly tokens: Loadable< readonly TokenRow[] >;
	readonly capabilities: Loadable< readonly CapabilityRow[] >;
	readonly audit: AuditState;
}

/** The reads that are made once and kept, each under the name of its member of the state. */
type Key = Exclude< keyof State, 'audit' >;

type Action =
	| { readonly type: 'LOADING'; readonly key: Key }
	| { readonly type: 'LOADED'; readonly key: Key; readonly data: unknown }
	| {
			readonly type: 'FAILED';
			readonly key: Key;
			readonly problem: ProblemView;
	  }
	| {
			readonly type: 'AUDIT_SEARCHED';
			readonly filters: AuditFilters;
			readonly generation: number;
	  }
	| {
			readonly type: 'AUDIT_PAGE';
			readonly generation: number;
			readonly rows: readonly AuditRow[];
			readonly next: string | null;
			readonly append: boolean;
	  }
	| {
			readonly type: 'AUDIT_FAILED';
			readonly generation: number;
			readonly problem: ProblemView;
	  };

const idle = { phase: 'idle', data: null, problem: null } as const;

const initial: State = {
	status: idle,
	effective: idle,
	modules: idle,
	tokens: idle,
	capabilities: idle,
	audit: {
		phase: 'idle',
		filters: {},
		rows: [],
		next: null,
		problem: null,
		generation: 0,
	},
};

function reducer( state: State = initial, action: Action ): State {
	switch ( action.type ) {
		case 'LOADING':
			return {
				...state,
				[ action.key ]: { phase: 'loading', data: null, problem: null },
			};
		case 'LOADED':
			return {
				...state,
				[ action.key ]: {
					phase: 'ready',
					data: action.data,
					problem: null,
				},
			};
		case 'FAILED':
			return {
				...state,
				[ action.key ]: {
					phase: 'failed',
					data: null,
					problem: action.problem,
				},
			};
		case 'AUDIT_SEARCHED':
			return {
				...state,
				audit: {
					phase: 'loading',
					filters: action.filters,
					rows: [],
					next: null,
					problem: null,
					generation: action.generation,
				},
			};
		case 'AUDIT_PAGE':
			// An answer to a search that was replaced since is dropped: it would put the
			// rows of one filter under the heading of another.
			return action.generation !== state.audit.generation
				? state
				: {
						...state,
						audit: {
							...state.audit,
							phase: 'ready',
							rows: action.append
								? [ ...state.audit.rows, ...action.rows ]
								: action.rows,
							next: action.next,
							problem: null,
						},
					};
		case 'AUDIT_FAILED':
			return action.generation !== state.audit.generation
				? state
				: {
						...state,
						audit: {
							...state.audit,
							phase: 'failed',
							problem: action.problem,
						},
					};
		default:
			return state;
	}
}

type Dispatch = ( action: Action ) => void;

/**
 * Runs one read and records how it ended. The refusal is described here, once, from the
 * document the client threw, so no screen has to know what a failed call looks like.
 *
 * @param dispatch where to record it
 * @param key      which read this is
 * @param read     the call
 * @param current  whether this is still the latest read of the key, so an answer that
 *                 arrives after a newer one began does not replace what that one found
 */
async function load< T >(
	dispatch: Dispatch,
	key: Key,
	read: () => Promise< T >,
	current: () => boolean = () => true
): Promise< void > {
	dispatch( { type: 'LOADING', key } );

	try {
		const data = await read();

		if ( current() ) {
			dispatch( { type: 'LOADED', key, data } );
		}
	} catch ( failure ) {
		if ( current() ) {
			dispatch( {
				type: 'FAILED',
				key,
				problem: describeProblem( failure ),
			} );
		}
	}
}

/**
 * Reads again something a screen already holds, without taking it away while it is read.
 * `load` marks a read as loading, which is right for the first read and wrong for this one:
 * the shell shows a spinner in place of the application while the caller's rights load, so
 * reading them again that way would remove the screen the person is working in. What is
 * held stays until the answer replaces it, and an answer that does not come leaves it as it
 * was.
 *
 * @param dispatch where to record it
 * @param key      which read this is
 * @param read     the call
 * @param current  whether this is still the latest read of the key
 */
async function refresh< T >(
	dispatch: Dispatch,
	key: Key,
	read: () => Promise< T >,
	current: () => boolean
): Promise< void > {
	try {
		const data = await read();

		if ( current() ) {
			dispatch( { type: 'LOADED', key, data } );
		}
	} catch {
		// The screens keep what they held; the result of the call that asked is not theirs.
	}
}

/**
 * Every item of a list, read a page at a time with the cursor each page answered. A screen
 * that lists everything reads everything, and a cursor is opaque: it is only ever handed
 * back as it was given.
 *
 * @param read one page, from the cursor the previous page answered or from the start
 */
async function everyPage< T >(
	read: (
		cursor: string | null
	) => Promise< { items: readonly T[]; next: string | null } >
): Promise< readonly T[] > {
	const items: T[] = [];
	let cursor: string | null = null;

	do {
		const page: { items: readonly T[]; next: string | null } =
			await read( cursor );
		items.push( ...page.items );
		cursor = page.next;
	} while ( cursor !== null );

	return items;
}

/**
 * The members of a page request: the size, and the cursor once there is one.
 * @param size
 * @param cursor
 */
function pageOf( size: number, cursor: string | null ) {
	return cursor === null ? { pageSize: size } : { pageSize: size, cursor };
}

/**
 * The filters that hold something, trimmed. A member that is empty narrows nothing, and
 * sending it would ask the capability to refuse it.
 *
 * @param given what the person typed
 */
function cleaned( given: AuditFilters ): AuditFilters {
	const filters: { -readonly [ K in keyof AuditFilters ]: string } = {};

	for ( const name of [ 'actor', 'capability', 'request_id' ] as const ) {
		const value = given[ name ]?.trim() ?? '';

		if ( value !== '' ) {
			filters[ name ] = value;
		}
	}

	return filters;
}

/**
 * The store, bound to one client.
 *
 * @param client the generated client, or anything that answers the calls the application makes
 */
export function createAdminStore( client: AdminApi ) {
	/** The number of the latest search, so an answer to an earlier one is known to be late. */
	let latest = 0;

	/**
	 * Reads one page of the trail and records how it ended. The filters and the number of
	 * the search are handed in rather than read from the store when the answer arrives: by
	 * then a newer search may have replaced them, and the request must be the one asked for.
	 *
	 * @param filters    the filters of the search this page belongs to
	 * @param generation the number of that search
	 * @param cursor     where the page starts, or null for the first
	 */
	const auditPage =
		( filters: AuditFilters, generation: number, cursor: string | null ) =>
		async ( { dispatch }: { dispatch: Dispatch } ) => {
			try {
				const answer = await client.auditListV1( {
					...pageOf( AUDIT_PAGE, cursor ),
					...filters,
				} );
				dispatch( {
					type: 'AUDIT_PAGE',
					generation,
					rows: answer.items,
					next: answer.next,
					append: cursor !== null,
				} );
			} catch ( failure ) {
				dispatch( {
					type: 'AUDIT_FAILED',
					generation,
					problem: describeProblem( failure ),
				} );
			}
		};

	/**
	 * Starts a new search of the trail. The rows of the last one are replaced, and an
	 * answer still on its way to it is ignored when it arrives.
	 *
	 * @param given what the person typed
	 */
	const search =
		( given: AuditFilters ) =>
		async ( {
			dispatch,
		}: {
			dispatch: ( action: unknown ) => Promise< void >;
		} ) => {
			const filters = cleaned( given );
			const generation = ++latest;

			await dispatch( { type: 'AUDIT_SEARCHED', filters, generation } );
			await dispatch( auditPage( filters, generation, null ) );
		};

	// Which read of a key began last. Reads of the same key can be in flight together, and
	// the answer of one that began earlier must not replace what a later one found.
	const began: Partial< Record< Key, number > > = {};
	const begin = ( key: Key ) => {
		const mine = ( began[ key ] ?? 0 ) + 1;
		began[ key ] = mine;

		return () => began[ key ] === mine;
	};

	/**
	 * Reads the tokens again, after something changed them.
	 * @param dispatch
	 */
	const reloadTokens = async ( dispatch: Dispatch ) =>
		load(
			dispatch,
			'tokens',
			async () =>
				everyPage( ( cursor ) =>
					client.tokenListV1( pageOf( LIST_PAGE, cursor ) )
				),
			begin( 'tokens' )
		);

	return createReduxStore( STORE_NAME, {
		reducer,
		selectors: {
			getStatus: ( state: State ): Loadable< StatusGetV1Output > =>
				state.status,
			getModules: ( state: State ): Loadable< readonly ModuleRow[] > =>
				state.modules,
			getEffective: ( state: State ): Loadable< Effective > =>
				state.effective,
			getTokens: ( state: State ): Loadable< readonly TokenRow[] > =>
				state.tokens,
			getCapabilities: (
				state: State
			): Loadable< readonly CapabilityRow[] > => state.capabilities,
			getAudit: ( state: State ): AuditState => state.audit,
			// Until the answer is in, the caller may use nothing: a control offered too
			// early is a request the site may refuse.
			mayUse: ( state: State, policy: string ): boolean =>
				state.effective.data !== null &&
				Object.hasOwn( state.effective.data, policy ),
		},
		actions: {
			searchAudit: search,
			/** Reads the page after the last one, under the same filters. */
			loadMoreAudit:
				() =>
				async ( {
					dispatch,
					select,
				}: {
					dispatch: ( action: unknown ) => Promise< void >;
					select: { getAudit: () => AuditState };
				} ) => {
					const { next, filters, generation } = select.getAudit();

					if ( next !== null ) {
						await dispatch(
							auditPage( filters, generation, next )
						);
					}
				},
			/**
			 * Issues a token. What Core answered is returned and kept nowhere: it holds
			 * the one time the value exists, and a store that kept it would show it again.
			 *
			 * @param input the label, the scope and the expiry
			 */
			issueToken:
				( input: TokenIssueV1Input ) =>
				async ( {
					dispatch,
				}: {
					dispatch: Dispatch;
				} ): Promise< Outcome< TokenIssueV1Output > > => {
					try {
						const data = await client.tokenIssueV1( input );
						await reloadTokens( dispatch );

						return { ok: true, data };
					} catch ( failure ) {
						return {
							ok: false,
							problem: describeProblem( failure ),
						};
					}
				},
			/**
			 * Runs a capability and says what it came to. The answer and the refusal are both
			 * an Execution, because the Runner shows both the same way: the status, how long
			 * it took, the id the answer carried and what it said. Nothing of it is kept in
			 * the store, since a result belongs to the screen that asked for it.
			 *
			 * @param call the capability, its input and the headers that ride beside it
			 */
			execute:
				( call: ExecuteRequest ) =>
				async ( {
					dispatch,
				}: {
					dispatch: Dispatch;
				} ): Promise< Execution > => {
					const meta: CoreResponseMeta = {};
					const request: CoreRequest = {
						meta,
						...( call.ifMatch ? { ifMatch: call.ifMatch } : {} ),
						...( call.idempotencyKey
							? { idempotencyKey: call.idempotencyKey }
							: {} ),
					};
					const started = performance.now();
					let outcome: Execution[ 'outcome' ];

					try {
						outcome = {
							ok: true,
							answer: await client.execute(
								call.key,
								call.input,
								request
							),
						};
					} catch ( failure ) {
						outcome = {
							ok: false,
							problem: describeProblem( failure ),
						};
					}

					// A write may have changed what the tokens screen and the caller's rights
					// hold, which were read once and kept. They are read again behind the screen,
					// and a read that fails leaves what was held and does not touch the result.
					if ( call.write && outcome.ok ) {
						await Promise.all( [
							refresh(
								dispatch,
								'tokens',
								() =>
									everyPage( ( cursor ) =>
										client.tokenListV1(
											pageOf( LIST_PAGE, cursor )
										)
									),
								begin( 'tokens' )
							),
							refresh(
								dispatch,
								'effective',
								async () =>
									( await client.capabilityEffectiveV1( {} ) )
										.capabilities,
								begin( 'effective' )
							),
						] );
					}

					return {
						key: call.key,
						// What the answer carried, and for a refusal what the problem
						// document did, since a refused call has no answer to read it from.
						status:
							meta.status ??
							( outcome.ok ? null : outcome.problem.status ),
						durationMs: Math.round( performance.now() - started ),
						requestId:
							meta.requestId ??
							( outcome.ok ? null : outcome.problem.requestId ),
						etag: meta.etag ?? null,
						outcome,
					};
				},
			/**
			 * The audit row a call left, found by the request id of its answer, or null when
			 * the trail holds none. The id is compared, not trusted to have filtered: a row
			 * of another request is not this call's row.
			 *
			 * @param requestId the id the answer carried
			 */
			findAuditRow:
				( requestId: string ) =>
				async (): Promise< Outcome< AuditRow | null > > => {
					try {
						const page = await client.auditListV1( {
							request_id: requestId,
							pageSize: 1,
						} );

						return {
							ok: true,
							data:
								page.items.find(
									( row ) => row.request_id === requestId
								) ?? null,
						};
					} catch ( failure ) {
						return {
							ok: false,
							problem: describeProblem( failure ),
						};
					}
				},
			/**
			 * Revokes a token, named by its identifier and never by itself.
			 *
			 * @param id what token.issue answered
			 */
			revokeToken:
				( id: number ) =>
				async ( {
					dispatch,
				}: {
					dispatch: Dispatch;
				} ): Promise< Outcome< TokenRevokeV1Output > > => {
					try {
						const data = await client.tokenRevokeV1( { id } );
						await reloadTokens( dispatch );

						return { ok: true, data };
					} catch ( failure ) {
						return {
							ok: false,
							problem: describeProblem( failure ),
						};
					}
				},
		},
		resolvers: {
			getStatus:
				() =>
				async ( { dispatch }: { dispatch: Dispatch } ) =>
					load( dispatch, 'status', async () =>
						client.statusGetV1( {} )
					),
			getEffective:
				() =>
				async ( { dispatch }: { dispatch: Dispatch } ) =>
					load(
						dispatch,
						'effective',
						async () =>
							( await client.capabilityEffectiveV1( {} ) )
								.capabilities,
						begin( 'effective' )
					),
			getModules:
				() =>
				async ( { dispatch }: { dispatch: Dispatch } ) =>
					load( dispatch, 'modules', async () =>
						everyPage( ( cursor ) =>
							client.moduleListV1( pageOf( LIST_PAGE, cursor ) )
						)
					),
			getTokens:
				() =>
				async ( { dispatch }: { dispatch: Dispatch } ) =>
					reloadTokens( dispatch ),
			getCapabilities:
				() =>
				async ( { dispatch }: { dispatch: Dispatch } ) =>
					load( dispatch, 'capabilities', async () =>
						[
							...( await everyPage( ( cursor ) =>
								client.capabilityListV1(
									pageOf( CAPABILITY_PAGE, cursor )
								)
							) ),
						].sort( ( a, b ) => ( a.key < b.key ? -1 : 1 ) )
					),
			// The first time a screen asks, the newest rows are loaded. A search that was
			// made before then stands: the screen asked for its answer, not for another.
			getAudit:
				() =>
				async ( {
					dispatch,
					select,
				}: {
					dispatch: ( action: unknown ) => Promise< void >;
					select: { getAudit: () => AuditState };
				} ) => {
					if ( select.getAudit().phase === 'idle' ) {
						await dispatch( search( {} ) );
					}
				},
		},
	} );
}
