import { useState } from '@wordpress/element';
import { Button, Modal, Notice } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import type {
	TokenIssueV1Output,
	TokenRevokeV1Output,
} from '@jooservices/core-client';
import type { ProblemView } from '../problem.ts';
import {
	STORE_NAME,
	type Loadable,
	type Outcome,
	type TokenRow,
} from '../store.ts';
import { LoadedView } from './LoadedView.tsx';
import { ProblemNotice } from './ProblemNotice.tsx';
import { TokenIssueForm } from './TokenIssueForm.tsx';

/** The action of the store this screen uses to take a token back. */
interface RevokeActions {
	revokeToken: ( id: number ) => Promise< Outcome< TokenRevokeV1Output > >;
}

/** What the screen reads from the store: the tokens, and whether the caller may change them. */
interface Selected {
	readonly tokens: Loadable< readonly TokenRow[] >;
	readonly mayManage: boolean;
}

/**
 * What credentials are out there: every token with its label, scope, last use, expiry and
 * state, newest first. A token is issued here, and its value is shown once, in a notice
 * that says so, and never again; it is taken back with a confirmation that names it.
 *
 * The right to issue and to revoke is the one the operations ask for. A caller without it
 * sees the list, which every account may read for its own tokens, and none of the controls.
 */
export function TokensScreen() {
	const [ issued, setIssued ] = useState< TokenIssueV1Output | null >( null );
	const [ confirming, setConfirming ] = useState< TokenRow | null >( null );
	const [ failure, setFailure ] = useState< ProblemView | null >( null );
	const { tokens, mayManage } = useSelect( ( select ): Selected => {
		const store = select( STORE_NAME ) as unknown as {
			getTokens: () => Loadable< readonly TokenRow[] >;
			getEffective: () => Loadable< unknown >;
			mayUse: ( policy: string ) => boolean;
		};

		// The rights are read first so that the answer is there when the screen is drawn.
		store.getEffective();

		return {
			tokens: store.getTokens(),
			mayManage: store.mayUse( 'manage_options' ),
		};
	}, [] );
	const { revokeToken } = useDispatch(
		STORE_NAME
	) as unknown as RevokeActions;

	const revoke = async ( token: TokenRow ) => {
		setConfirming( null );
		const outcome = await revokeToken( token.id );
		setFailure( outcome.ok ? null : outcome.problem );
	};

	return (
		<>
			{ issued !== null && (
				<Notice
					status="warning"
					isDismissible={ false }
					// What a screen reader is told is a sentence, never the value: WordPress
					// keeps what is spoken in a live region on the page, and a token put
					// there would outlive the notice that showed it.
					spokenMessage={ __(
						'A token was issued. Copy it now; it will not be shown again.',
						'joos'
					) }
				>
					<p>
						{ __(
							'Copy this token now. It will not be shown again.',
							'joos'
						) }
					</p>
					<p>
						<code className="joos-core-token-value">
							{ issued.token }
						</code>
					</p>
					<Button
						variant="secondary"
						onClick={ () => setIssued( null ) }
					>
						{ __( 'Done', 'joos' ) }
					</Button>
				</Notice>
			) }

			{ mayManage && <TokenIssueForm onIssued={ setIssued } /> }

			{ failure !== null && <ProblemNotice problem={ failure } /> }

			<LoadedView read={ tokens }>
				{ ( rows ) =>
					rows.length === 0 ? (
						<p>{ __( 'No token has been issued.', 'joos' ) }</p>
					) : (
						<table className="widefat striped joos-core-tokens">
							<thead>
								<tr>
									<th>{ __( 'Label', 'joos' ) }</th>
									<th>{ __( 'Scope', 'joos' ) }</th>
									<th>{ __( 'Last used', 'joos' ) }</th>
									<th>{ __( 'Expires', 'joos' ) }</th>
									<th>{ __( 'State', 'joos' ) }</th>
									<th />
								</tr>
							</thead>
							<tbody>
								{ rows.map( ( row ) => (
									<tr key={ row.id }>
										<td>{ row.label }</td>
										<td>
											{ row.capabilities?.join( ', ' ) ??
												__( 'Unreadable', 'joos' ) }
										</td>
										<td>
											{ row.last_used_at ??
												__( 'Never', 'joos' ) }
										</td>
										<td>
											{ row.expires_at ??
												__( 'Never', 'joos' ) }
										</td>
										<td>
											{ row.revoked
												? sprintf(
														/* translators: %s: when the token was revoked. */
														__(
															'Revoked %s',
															'joos'
														),
														String( row.revoked_at )
													)
												: __( 'Active', 'joos' ) }
										</td>
										<td>
											{ mayManage && ! row.revoked && (
												<Button
													variant="secondary"
													isDestructive
													onClick={ () =>
														setConfirming( row )
													}
												>
													{ __( 'Revoke', 'joos' ) }
												</Button>
											) }
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					)
				}
			</LoadedView>

			{ confirming !== null && (
				<Modal
					title={ __( 'Revoke token', 'joos' ) }
					onRequestClose={ () => setConfirming( null ) }
				>
					<p>
						{ sprintf(
							/* translators: 1: the label of the token, 2: its identifier. */
							__(
								'Revoke the token “%1$s” (#%2$d)? Anything using it is refused from then on.',
								'joos'
							),
							confirming.label,
							confirming.id
						) }
					</p>
					<Button
						variant="secondary"
						onClick={ () => setConfirming( null ) }
					>
						{ __( 'Cancel', 'joos' ) }
					</Button>
					<Button
						variant="primary"
						isDestructive
						onClick={ () => void revoke( confirming ) }
					>
						{ __( 'Revoke token', 'joos' ) }
					</Button>
				</Modal>
			) }
		</>
	);
}
