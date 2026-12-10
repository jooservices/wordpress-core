import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { STORE_NAME, type Loadable, type ModuleRow } from '../store.ts';
import { LoadedView } from './LoadedView.tsx';

/**
 * What is loaded: every module the lifecycle recorded, with its version and state, and for
 * a failed module the reason it recorded. Nothing is judged here; the row is the
 * lifecycle's own, so a failure is shown with the words the lifecycle wrote.
 */
export function ModulesScreen() {
	const modules = useSelect(
		( select ) =>
			(
				select( STORE_NAME ) as unknown as {
					getModules: () => Loadable< readonly ModuleRow[] >;
				}
			 ).getModules(),
		[]
	);

	return (
		<LoadedView read={ modules }>
			{ ( rows ) =>
				rows.length === 0 ? (
					<p>{ __( 'No module is installed.', 'joos' ) }</p>
				) : (
					<table className="widefat striped joos-core-modules">
						<thead>
							<tr>
								<th>{ __( 'Module', 'joos' ) }</th>
								<th>{ __( 'Version', 'joos' ) }</th>
								<th>{ __( 'State', 'joos' ) }</th>
								<th>{ __( 'Reason', 'joos' ) }</th>
								<th>{ __( 'Updated', 'joos' ) }</th>
							</tr>
						</thead>
						<tbody>
							{ rows.map( ( row ) => (
								<tr
									key={ row.module }
									className={
										row.state === 'failed'
											? 'joos-core-module--failed'
											: ''
									}
								>
									<td>{ row.module }</td>
									<td>{ row.version }</td>
									<td>{ row.state }</td>
									<td>{ row.message }</td>
									<td>{ row.updated_at }</td>
								</tr>
							) ) }
						</tbody>
					</table>
				)
			}
		</LoadedView>
	);
}
