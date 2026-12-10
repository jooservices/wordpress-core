import { useSelect } from '@wordpress/data';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { StatusGetV1Output } from '@jooservices/core-client';
import { STORE_NAME, type Loadable } from '../store.ts';
import { LoadedView } from './LoadedView.tsx';

/**
 * What to say about one runtime. A version that could not be read is not below the floor,
 * it is unchecked: reporting it as a finding would claim what was not measured.
 *
 * @param version   the version the runtime reported, or null when it could not be read
 * @param supported whether Core accepts it
 */
function verdict( version: string | null, supported: boolean ): string {
	if ( version === null ) {
		return __( 'Could not be checked', 'joos' );
	}

	return supported
		? __( 'Supported', 'joos' )
		: __( 'Below the minimum', 'joos' );
}

/**
 * One runtime, against the floor Core asks of it.
 * @param root0
 * @param root0.name
 * @param root0.version
 * @param root0.minimum
 * @param root0.supported
 */
function Runtime( {
	name,
	version,
	minimum,
	supported,
}: {
	name: string;
	version: string | null;
	minimum: string;
	supported: boolean;
} ) {
	return (
		<tr>
			<th scope="row">{ name }</th>
			<td>{ version ?? __( 'Unknown', 'joos' ) }</td>
			<td>{ minimum }</td>
			<td>{ verdict( version, supported ) }</td>
		</tr>
	);
}

/**
 * Whether anything is broken: the versions against their floors, the state of the schema
 * with every pending migration by name, how the container was loaded and what the modules
 * are doing. It mirrors what Site Health would ask, from the one answer Core gives.
 */
export function StatusScreen() {
	const status = useSelect(
		( select ) =>
			(
				select( STORE_NAME ) as unknown as {
					getStatus: () => Loadable< StatusGetV1Output >;
				}
			 ).getStatus(),
		[]
	);

	return (
		<LoadedView read={ status }>
			{ ( answer ) => (
				<>
					<table className="widefat striped joos-core-versions">
						<thead>
							<tr>
								<th>{ __( 'Component', 'joos' ) }</th>
								<th>{ __( 'Running', 'joos' ) }</th>
								<th>{ __( 'Minimum', 'joos' ) }</th>
								<th>{ __( 'Status', 'joos' ) }</th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<th scope="row">
									{ __( 'JOOservices Core', 'joos' ) }
								</th>
								<td>{ answer.core.version }</td>
								<td />
								<td />
							</tr>
							<Runtime name="PHP" { ...answer.php } />
							<Runtime name="WordPress" { ...answer.wordpress } />
						</tbody>
					</table>

					<h2>{ __( 'Schema', 'joos' ) }</h2>
					{ answer.schema.up_to_date ? (
						<p>{ __( 'The schema is up to date.', 'joos' ) }</p>
					) : (
						<ul className="joos-core-pending">
							{ answer.schema.pending.map( ( owner ) => (
								<li key={ owner.owner }>
									<strong>{ owner.owner }</strong>
									<ul>
										{ owner.ids.map( ( id ) => (
											<li key={ id }>{ id }</li>
										) ) }
									</ul>
								</li>
							) ) }
						</ul>
					) }

					<h2>{ __( 'Container', 'joos' ) }</h2>
					<p>
						{ answer.container.compiled
							? __( 'The container is compiled.', 'joos' )
							: __(
									'The container is not compiled; Core is using its runtime fallback.',
									'joos'
								) }
					</p>

					<h2>{ __( 'Modules', 'joos' ) }</h2>
					{ answer.modules.total === 0 ? (
						<p>{ __( 'No module is recorded.', 'joos' ) }</p>
					) : (
						<>
							<p>
								{ sprintf(
									/* translators: %d: how many modules the lifecycle recorded. */
									_n(
										'%d module',
										'%d modules',
										answer.modules.total,
										'joos'
									),
									answer.modules.total
								) }
							</p>
							<ul className="joos-core-module-counts">
								{ Object.entries( answer.modules.states ).map(
									( [ state, count ] ) => (
										<li key={ state }>
											{ state }: { count }
										</li>
									)
								) }
							</ul>
						</>
					) }
				</>
			) }
		</LoadedView>
	);
}
