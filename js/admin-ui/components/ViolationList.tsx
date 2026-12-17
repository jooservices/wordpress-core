import { __, _n, sprintf } from '@wordpress/i18n';
import type { Verdict } from '../validation/bridge.ts';

/**
 * What the validator says of the payload: where Core would refuse it, each place by the
 * pointer Core reports for it so a message here means what the same message from the
 * server means, or that Core would accept it, or that this page could not check it.
 *
 * @param props
 * @param props.verdict what the validator said
 */
export function ViolationList( { verdict }: { verdict: Verdict } ) {
	if ( verdict.kind === 'unchecked' ) {
		return (
			<p className="joos-core-unchecked">
				{ __(
					'This page could not check the payload. Core will when it is sent.',
					'joos'
				) }
			</p>
		);
	}

	if ( verdict.kind === 'accepted' ) {
		return (
			<p className="joos-core-acceptable">
				{ __( 'Core would accept this payload.', 'joos' ) }
			</p>
		);
	}

	const { violations } = verdict;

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
