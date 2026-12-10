import { useState } from '@wordpress/element';
import { Button, Spinner, TextControl } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { STORE_NAME, type AuditFilters, type AuditState } from '../store.ts';
import { ProblemNotice } from './ProblemNotice.tsx';

/** The three filters as the person typed them, before they are cleaned and sent. */
interface Typed {
	readonly actor: string;
	readonly capability: string;
	readonly request_id: string;
}

const NONE: Typed = { actor: '', capability: '', request_id: '' };

/** The actions of the store this screen uses. */
interface AuditActions {
	searchAudit: ( filters: AuditFilters ) => Promise< void >;
	loadMoreAudit: () => Promise< void >;
}

/**
 * Who changed what: the audit trail, newest first, narrowed by actor, capability and
 * request id, which combine. A page is read at a time and the next one is asked for on
 * request, with the cursor the page before answered.
 */
export function AuditScreen() {
	const [ typed, setTyped ] = useState< Typed >( NONE );
	const audit = useSelect(
		( select ) =>
			(
				select( STORE_NAME ) as unknown as {
					getAudit: () => AuditState;
				}
			 ).getAudit(),
		[]
	);
	const { searchAudit, loadMoreAudit } = useDispatch(
		STORE_NAME
	) as unknown as AuditActions;

	const field = ( name: keyof Typed, label: string ) => (
		<TextControl
			__nextHasNoMarginBottom
			label={ label }
			value={ typed[ name ] }
			onChange={ ( value: string ) =>
				setTyped( { ...typed, [ name ]: value } )
			}
		/>
	);

	return (
		<>
			<form
				className="joos-core-audit-filters"
				onSubmit={ ( event ) => {
					event.preventDefault();
					void searchAudit( typed );
				} }
			>
				{ field( 'actor', __( 'Actor', 'joos' ) ) }
				{ field( 'capability', __( 'Capability', 'joos' ) ) }
				{ field( 'request_id', __( 'Request id', 'joos' ) ) }
				<Button variant="primary" type="submit">
					{ __( 'Search', 'joos' ) }
				</Button>
				<Button
					variant="secondary"
					onClick={ () => {
						setTyped( NONE );
						void searchAudit( NONE );
					} }
				>
					{ __( 'Clear', 'joos' ) }
				</Button>
			</form>

			{ audit.problem !== null && (
				<ProblemNotice problem={ audit.problem } />
			) }

			{ audit.phase === 'loading' && <Spinner /> }

			{ audit.rows.length > 0 && (
				<table className="widefat striped joos-core-audit">
					<thead>
						<tr>
							<th>{ __( 'When (UTC)', 'joos' ) }</th>
							<th>{ __( 'Actor', 'joos' ) }</th>
							<th>{ __( 'Capability', 'joos' ) }</th>
							<th>{ __( 'Result', 'joos' ) }</th>
							<th>{ __( 'Request', 'joos' ) }</th>
							<th>{ __( 'ms', 'joos' ) }</th>
							<th>{ __( 'Context', 'joos' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ audit.rows.map( ( row ) => (
							<tr key={ row.id }>
								<td>{ row.created_at }</td>
								<td>{ row.actor }</td>
								<td>{ row.capability }</td>
								<td>{ row.result }</td>
								<td>{ row.request_id }</td>
								<td>{ row.duration_ms }</td>
								<td>
									{ row.context !== null && (
										<details>
											<summary>
												{ __( 'Show', 'joos' ) }
											</summary>
											<pre>
												{ JSON.stringify(
													row.context,
													null,
													2
												) }
											</pre>
										</details>
									) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }

			{ audit.phase === 'ready' && audit.rows.length === 0 && (
				<p>{ __( 'No row matches.', 'joos' ) }</p>
			) }

			{ audit.next !== null && (
				<Button
					variant="secondary"
					onClick={ () => void loadMoreAudit() }
				>
					{ __( 'Load more', 'joos' ) }
				</Button>
			) }
		</>
	);
}
