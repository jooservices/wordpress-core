/**
 * What the application knows about the site, in one store the screens read.
 *
 * Everything in it arrives through the generated client, so the shape of a value is the
 * shape the contract declares and a change to the API is a type error here before it is a
 * blank screen there. A read is made the first time a screen selects it, and only once;
 * a refusal is kept as the problem document Core answered, and the screen shows that.
 */

import { createReduxStore } from '@wordpress/data';
import type { CoreClient } from '@jooservices/core-client';
import { describeProblem, type ProblemView } from './problem.ts';

/** The name the store is registered under. */
export const STORE_NAME = 'joos/core-admin';

/** The two calls the shell makes, so a test can hand in answers and refusals. */
export type AdminApi = Pick<
	CoreClient,
	'statusGetV1' | 'capabilityEffectiveV1'
>;

/** Where one read stands. */
export interface Loadable< T > {
	readonly phase: 'idle' | 'loading' | 'ready' | 'failed';
	readonly data: T | null;
	readonly problem: ProblemView | null;
}

/** The policies the caller holds, each with where it comes from, as the site reported. */
export type Effective = Readonly< Record< string, unknown > >;

interface State {
	readonly version: Loadable< string >;
	readonly effective: Loadable< Effective >;
}

type Key = keyof State;

type Action =
	| { readonly type: 'LOADING'; readonly key: Key }
	| { readonly type: 'LOADED'; readonly key: Key; readonly data: unknown }
	| {
			readonly type: 'FAILED';
			readonly key: Key;
			readonly problem: ProblemView;
	  };

const idle = { phase: 'idle', data: null, problem: null } as const;

const initial: State = { version: idle, effective: idle };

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
		default:
			return state;
	}
}

/**
 * Runs one read and records how it ended. The refusal is described here, once, from the
 * document the client threw, so no screen has to know what a failed call looks like.
 */
type Dispatch = ( action: Action ) => void;

async function load< T >(
	dispatch: Dispatch,
	key: Key,
	read: () => Promise< T >
): Promise< void > {
	dispatch( { type: 'LOADING', key } );

	try {
		dispatch( { type: 'LOADED', key, data: await read() } );
	} catch ( failure ) {
		dispatch( {
			type: 'FAILED',
			key,
			problem: describeProblem( failure ),
		} );
	}
}

/**
 * The store, bound to one client.
 *
 * @param client the generated client, or anything that answers the two calls the shell makes
 */
export function createAdminStore( client: AdminApi ) {
	return createReduxStore( STORE_NAME, {
		reducer,
		selectors: {
			getCoreVersion: ( state: State ): Loadable< string > =>
				state.version,
			getEffective: ( state: State ): Loadable< Effective > =>
				state.effective,
			// Until the answer is in, the caller may use nothing: a control offered too
			// early is a request the site may refuse.
			mayUse: ( state: State, policy: string ): boolean =>
				state.effective.data !== null &&
				Object.hasOwn( state.effective.data, policy ),
		},
		resolvers: {
			getCoreVersion:
				() =>
				async ( { dispatch }: { dispatch: Dispatch } ) =>
					load(
						dispatch,
						'version',
						async () =>
							( await client.statusGetV1( {} ) ).core.version
					),
			getEffective:
				() =>
				async ( { dispatch }: { dispatch: Dispatch } ) =>
					load(
						dispatch,
						'effective',
						async () =>
							( await client.capabilityEffectiveV1( {} ) )
								.capabilities
					),
		},
	} );
}
