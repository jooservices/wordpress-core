import { Spinner } from '@wordpress/components';
import type { ReactNode } from 'react';
import type { Loadable } from '../store.ts';
import { ProblemNotice } from './ProblemNotice.tsx';

/**
 * A read, shown the one way every screen shows it: a spinner until it has an answer, the
 * refusal Core gave when it was refused, and what it holds once it is ready.
 *
 * It is the one place a refused read becomes something on a screen, so no screen can show
 * an empty page for a failure and none has to know what a failed read looks like.
 *
 * @param props
 * @param props.read     the read to show
 * @param props.children what to draw when the read holds its answer
 */
export function LoadedView< T >( {
	read,
	children,
}: {
	read: Loadable< T >;
	children: ( data: T ) => ReactNode;
} ) {
	if ( read.phase === 'failed' && read.problem !== null ) {
		return <ProblemNotice problem={ read.problem } />;
	}

	// A read that is ready always holds its answer. One that does not is a fault of the
	// store, and drawing the screen with nothing would say something untrue about the site.
	if ( read.phase !== 'ready' || read.data === null ) {
		return <Spinner />;
	}

	return <>{ children( read.data ) }</>;
}
