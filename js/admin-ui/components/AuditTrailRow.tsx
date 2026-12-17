import { useDispatch } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { STORE_NAME, type AuditRow, type Outcome } from '../store.ts';
import { ProblemNotice } from './ProblemNotice.tsx';

/** What the audit lookup of one call has come to. */
type Lookup =
	| { readonly phase: 'looking' }
	| { readonly phase: 'found'; readonly row: AuditRow }
	| { readonly phase: 'none' }
	| { readonly phase: 'failed'; readonly outcome: Outcome< never > };

/**
 * The audit row a call left, found by the request id of the answer, so a row of the audit
 * screen can be matched to the call that made it. A call that left no row says so: the
 * trail records what a capability's audit rule asks it to, and an absent row is a fact the
 * person is owed, not a gap to hide.
 *
 * @param props
 * @param props.requestId the id the answer carried
 */
export function AuditTrailRow( { requestId }: { requestId: string } ) {
	const { findAuditRow } = useDispatch( STORE_NAME ) as unknown as {
		findAuditRow: ( id: string ) => Promise< Outcome< AuditRow | null > >;
	};
	const [ lookup, setLookup ] = useState< Lookup >( { phase: 'looking' } );

	useEffect( () => {
		let current = true;
		setLookup( { phase: 'looking' } );

		void findAuditRow( requestId ).then( ( outcome ) => {
			if ( ! current ) {
				return;
			}

			if ( ! outcome.ok ) {
				setLookup( {
					phase: 'failed',
					outcome: outcome as Outcome< never >,
				} );
			} else {
				setLookup(
					outcome.data === null
						? { phase: 'none' }
						: { phase: 'found', row: outcome.data }
				);
			}
		} );

		return () => {
			current = false;
		};
	}, [ requestId, findAuditRow ] );

	return (
		<div className="joos-core-audit-row">
			<h4>{ __( 'Audit row', 'joos' ) }</h4>
			{ lookup.phase === 'looking' && <Spinner /> }
			{ lookup.phase === 'none' && (
				<p>{ __( 'This call left no audit row.', 'joos' ) }</p>
			) }
			{ lookup.phase === 'failed' && lookup.outcome.ok === false && (
				<ProblemNotice problem={ lookup.outcome.problem } />
			) }
			{ lookup.phase === 'found' && (
				<dl>
					<dt>{ __( 'Capability', 'joos' ) }</dt>
					<dd>{ lookup.row.capability }</dd>
					<dt>{ __( 'Actor', 'joos' ) }</dt>
					<dd>{ lookup.row.actor }</dd>
					<dt>{ __( 'Result', 'joos' ) }</dt>
					<dd>{ lookup.row.result }</dd>
					<dt>{ __( 'Duration', 'joos' ) }</dt>
					<dd>{ lookup.row.duration_ms } ms</dd>
					<dt>{ __( 'Request', 'joos' ) }</dt>
					<dd>
						<code>{ lookup.row.request_id }</code>
					</dd>
					<dt>{ __( 'When', 'joos' ) }</dt>
					<dd>{ lookup.row.created_at }</dd>
				</dl>
			) }
		</div>
	);
}
