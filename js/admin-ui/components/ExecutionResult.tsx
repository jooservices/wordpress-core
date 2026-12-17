import { __ } from '@wordpress/i18n';
import type { Execution } from '../store.ts';
import { AuditTrailRow } from './AuditTrailRow.tsx';
import { ProblemNotice } from './ProblemNotice.tsx';

/**
 * What a call came to, shown the one way whatever it was: the status, how long it took,
 * the request id its answer carried, the validator it reported, and then the answer or the
 * problem document, with the audit row the call left.
 *
 * @param props
 * @param props.execution           what the call came to
 * @param props.title
 * @param props.sent                the headers that rode beside the input, shown so the answer is
 *                                  read against what was asked
 * @param props.sent.ifMatch
 * @param props.sent.idempotencyKey
 */
export function ExecutionResult( {
	execution,
	title,
	sent,
}: {
	execution: Execution;
	title: string;
	sent: { ifMatch: string; idempotencyKey: string };
} ) {
	return (
		<section className="joos-core-result">
			<h3>{ title }</h3>
			<dl aria-live="polite">
				<dt>{ __( 'Status', 'joos' ) }</dt>
				<dd className="joos-core-result__status">
					{ execution.status ?? __( 'No answer', 'joos' ) }
				</dd>
				<dt>{ __( 'Duration', 'joos' ) }</dt>
				<dd className="joos-core-result__duration">
					{ execution.durationMs } ms
				</dd>
				<dt>{ __( 'Request', 'joos' ) }</dt>
				<dd>
					{ execution.requestId === null ? (
						__( 'None', 'joos' )
					) : (
						<code className="joos-core-result__request">
							{ execution.requestId }
						</code>
					) }
				</dd>
				{ execution.etag !== null && (
					<>
						<dt>ETag</dt>
						<dd>
							<code className="joos-core-result__etag">
								{ execution.etag }
							</code>
						</dd>
					</>
				) }
				{ sent.ifMatch !== '' && (
					<>
						<dt>If-Match</dt>
						<dd>
							<code>{ sent.ifMatch }</code>
						</dd>
					</>
				) }
				{ sent.idempotencyKey !== '' && (
					<>
						<dt>Idempotency-Key</dt>
						<dd>
							<code>{ sent.idempotencyKey }</code>
						</dd>
					</>
				) }
			</dl>
			{ execution.outcome.ok ? (
				<pre className="joos-core-answer">
					{ JSON.stringify( execution.outcome.answer, null, 2 ) }
				</pre>
			) : (
				<ProblemNotice problem={ execution.outcome.problem } />
			) }
			{ execution.requestId !== null && (
				<AuditTrailRow requestId={ execution.requestId } />
			) }
		</section>
	);
}
