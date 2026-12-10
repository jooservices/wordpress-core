import { __ } from '@wordpress/i18n';
import { useAvailability } from './useAvailability.ts';

/**
 * Where every caller lands: that Core is running, and which capabilities this caller may
 * not run and why. A control the caller cannot use is not drawn anywhere, so this is the
 * one place that says what is missing and the reason the server would give for it.
 */
export function OverviewScreen() {
	const { unavailable } = useAvailability();

	return (
		<>
			<p>
				{ __(
					'JOOservices Core is running. Choose a screen to look closer.',
					'joos'
				) }
			</p>
			{ unavailable.length > 0 && (
				<>
					<h2>{ __( 'Unavailable to you', 'joos' ) }</h2>
					<ul className="joos-core-unavailable">
						{ unavailable.map( ( one ) => (
							<li key={ one.key }>
								<code>{ one.key }</code>
								<code>{ one.reason }</code>
								<span>{ one.detail }</span>
							</li>
						) ) }
					</ul>
				</>
			) }
		</>
	);
}
