import { __, _n, sprintf } from '@wordpress/i18n';
import type { Violation } from '../validation/validator.ts';

/**
 * Where a payload would be refused, each place by the pointer the server reports for it,
 * so a message here means what the same message from the server means. Nothing is drawn
 * for a payload that is acceptable.
 *
 * @param props
 * @param props.violations the refused places
 */
export function ViolationList( {
	violations,
}: {
	violations: readonly Violation[];
} ) {
	if ( violations.length === 0 ) {
		return (
			<p className="joos-core-acceptable">
				{ __( 'Core would accept this payload.', 'joos' ) }
			</p>
		);
	}

	return (
		<div className="joos-core-violations" role="status">
			<p>
				{ sprintf(
					/* translators: %d: how many places of the payload Core would refuse. */
					_n(
						'Core would refuse this payload at %d place.',
						'Core would refuse this payload at %d places.',
						violations.length,
						'joos'
					),
					violations.length
				) }
			</p>
			<ul>
				{ violations.map( ( violation ) => (
					<li key={ violation.pointer }>
						<code>
							{ violation.pointer ||
								__( '(whole input)', 'joos' ) }
						</code>{ ' ' }
						{ violation.message }
					</li>
				) ) }
			</ul>
		</div>
	);
}
