import { Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import type { ProblemView } from '../problem.ts';

/**
 * A refusal, shown from the problem document Core answered.
 *
 * It is the one place a failed call becomes something on a screen, so every screen shows
 * a refusal the same way and none of them has to know what a failed call looks like. The
 * request id is there because it is what a person quotes when they ask why.
 * @param root0
 * @param root0.problem
 */
export function ProblemNotice( { problem }: { problem: ProblemView } ) {
	return (
		<Notice
			status="error"
			isDismissible={ false }
			className="joos-core-problem"
		>
			<p>
				<strong>{ problem.title }</strong>
			</p>
			<p>{ problem.detail }</p>
			{ problem.fields.length > 0 && (
				<ul>
					{ problem.fields.map( ( field ) => (
						<li key={ field.path }>
							<code>{ field.path }</code> { field.message }
						</li>
					) ) }
				</ul>
			) }
			<p className="joos-core-problem__meta">
				<code>{ problem.code }</code>
				{ problem.requestId !== null && (
					<>
						{ ' ' }
						{ __( 'Request', 'joos' ) }{ ' ' }
						<code>{ problem.requestId }</code>
					</>
				) }
			</p>
		</Notice>
	);
}
