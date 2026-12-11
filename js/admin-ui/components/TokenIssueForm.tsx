import { useState } from '@wordpress/element';
import { Button, CheckboxControl, TextControl } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import type {
	TokenIssueV1Input,
	TokenIssueV1Output,
} from '@jooservices/core-client';
import type { ProblemView } from '../problem.ts';
import {
	STORE_NAME,
	type CapabilityRow,
	type Loadable,
	type Outcome,
} from '../store.ts';
import { LoadedView } from './LoadedView.tsx';
import { ProblemNotice } from './ProblemNotice.tsx';

/** The action of the store this form uses. */
interface IssueActions {
	issueToken: (
		input: TokenIssueV1Input
	) => Promise< Outcome< TokenIssueV1Output > >;
}

/**
 * The expiry the person typed, in whole days, or nothing when it is not that. A value that
 * is not a positive whole number is not sent: the token then does not expire, which is the
 * form's own default and not a guess at what was meant.
 *
 * @param typed the text of the field
 */
function days( typed: string ): number | null {
	return /^[1-9][0-9]*$/.test( typed.trim() ) ? Number( typed ) : null;
}

/**
 * Issues a token: a label, a scope chosen from the capabilities this installation
 * registered, and an optional expiry. What Core answered is handed to the caller of the
 * form and kept nowhere here, because it holds the one time the value is shown.
 *
 * @param props
 * @param props.onIssued called with what Core answered when a token was issued
 */
export function TokenIssueForm( {
	onIssued,
}: {
	onIssued: ( issued: TokenIssueV1Output ) => void;
} ) {
	const [ label, setLabel ] = useState( '' );
	const [ expiry, setExpiry ] = useState( '' );
	const [ chosen, setChosen ] = useState< readonly string[] >( [] );
	const [ problem, setProblem ] = useState< ProblemView | null >( null );
	const keys = useSelect(
		( select ) =>
			(
				select( STORE_NAME ) as unknown as {
					getCapabilities: () => Loadable< readonly CapabilityRow[] >;
				}
			 ).getCapabilities(),
		[]
	);
	const { issueToken } = useDispatch( STORE_NAME ) as unknown as IssueActions;

	const toggle = ( key: string, on: boolean ) =>
		setChosen(
			on ? [ ...chosen, key ] : chosen.filter( ( one ) => one !== key )
		);

	const issue = async () => {
		const expires = days( expiry );
		const outcome = await issueToken( {
			label: label.trim(),
			capabilities: [ ...chosen ],
			...( expires === null ? {} : { expires_in_days: expires } ),
		} );

		if ( outcome.ok ) {
			setProblem( null );
			setLabel( '' );
			setExpiry( '' );
			setChosen( [] );
			onIssued( outcome.data );
		} else {
			setProblem( outcome.problem );
		}
	};

	return (
		<LoadedView read={ keys }>
			{ ( available ) => (
				<form
					className="joos-core-issue"
					onSubmit={ ( event ) => {
						event.preventDefault();
						void issue();
					} }
				>
					<h2>{ __( 'Issue a token', 'joos' ) }</h2>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Label', 'joos' ) }
						value={ label }
						onChange={ setLabel }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Expires in days (optional)', 'joos' ) }
						value={ expiry }
						onChange={ setExpiry }
					/>
					<fieldset className="joos-core-scope">
						<legend>
							{ __( 'What the token may run', 'joos' ) }
						</legend>
						{ available.map( ( { key } ) => (
							<CheckboxControl
								__nextHasNoMarginBottom
								key={ key }
								label={ key }
								checked={ chosen.includes( key ) }
								onChange={ ( on: boolean ) =>
									toggle( key, on )
								}
							/>
						) ) }
					</fieldset>
					{ problem !== null && (
						<ProblemNotice problem={ problem } />
					) }
					<Button
						variant="primary"
						type="submit"
						disabled={ label.trim() === '' || chosen.length === 0 }
					>
						{ __( 'Issue token', 'joos' ) }
					</Button>
				</form>
			) }
		</LoadedView>
	);
}
