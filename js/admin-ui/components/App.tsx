import { useEffect, useState } from '@wordpress/element';
import { Card, CardBody, CardHeader, Spinner } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { policyOf } from '../availability.ts';
import { resolveScreen, visibleScreens } from '../router.ts';
import { SCREENS, type AppScreen } from '../screens.tsx';
import { STORE_NAME } from '../store.ts';
import type { Effective, Loadable } from '../store.ts';
import type { StatusGetV1Output } from '@jooservices/core-client';
import { ProblemNotice } from './ProblemNotice.tsx';

/** A read that was never made, for the version of a caller who may not read it. */
const NOT_READ: Loadable< StatusGetV1Output > = {
	phase: 'idle',
	data: null,
	problem: null,
};

/** What the shell reads from the store, in one place so a screen never selects twice. */
interface Selected {
	readonly status: Loadable< StatusGetV1Output >;
	readonly effective: Loadable< Effective >;
	readonly mayUse: ( policy: string ) => boolean;
}

/**
 * The shell every screen lands in: a title with the version of the Core it talks to, a
 * navigation of the screens this caller may use, and the screen the address asks for.
 *
 * The caller's rights are loaded before anything is offered, so a link is never drawn
 * for a screen whose data the site would refuse. While they load there is a spinner, and
 * if they cannot be loaded the refusal is shown instead of an application with no screens.
 * @param root0
 * @param root0.screens
 */
export function App( {
	screens = SCREENS,
}: {
	screens?: readonly AppScreen[];
} ) {
	const address = useAddress();
	const { status, effective, mayUse } = useSelect( ( select ): Selected => {
		const store = select( STORE_NAME ) as unknown as {
			getStatus: () => Loadable< StatusGetV1Output >;
			getEffective: () => Loadable< Effective >;
			mayUse: ( policy: string ) => boolean;
		};

		const rights = store.getEffective();

		return {
			// The version is shown beside the title, and it is read only for a caller who
			// may read the status: asking for it would be a request the site refuses.
			status: store.mayUse( policyOf( 'status.get@v1' ) )
				? store.getStatus()
				: NOT_READ,
			effective: rights,
			mayUse: ( policy ) => store.mayUse( policy ),
		};
	}, [] );

	if ( effective.phase === 'failed' && effective.problem !== null ) {
		return <ProblemNotice problem={ effective.problem } />;
	}

	if ( effective.phase !== 'ready' ) {
		return <Spinner />;
	}

	const current = resolveScreen( address, screens, mayUse );
	const offered = visibleScreens( screens, mayUse );

	return (
		<div className="joos-core-admin">
			<h1>
				{ __( 'JOOcore', 'joos' ) }
				{ status.data !== null && (
					<small className="joos-core-admin__version">
						{ ' ' }
						{ status.data.core.version }
					</small>
				) }
			</h1>
			<nav aria-label={ __( 'JOOcore screens', 'joos' ) }>
				<ul className="joos-core-admin__nav">
					{ offered.map( ( screen ) => (
						<li key={ screen.id }>
							<a
								href={ '#/' + screen.id }
								aria-current={
									screen.id === current.id
										? 'page'
										: undefined
								}
							>
								{ screen.title }
							</a>
						</li>
					) ) }
				</ul>
			</nav>
			<Card>
				<CardHeader>{ current.title }</CardHeader>
				<CardBody>
					{ ( current as ( typeof SCREENS )[ number ] ).render() }
				</CardBody>
			</Card>
		</div>
	);
}

/** The hash of the page, kept current as the person moves between screens. */
function useAddress(): string {
	const [ address, setAddress ] = useState( window.location.hash );

	useEffect( () => {
		const follow = () => setAddress( window.location.hash );
		window.addEventListener( 'hashchange', follow );

		return () => window.removeEventListener( 'hashchange', follow );
	}, [] );

	return address;
}
