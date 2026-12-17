import { Button } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * The question asked before a write is made: which capability, with what payload, and what
 * it will change. The payload shown is the one that will be sent, as the request carries
 * it, so what is confirmed is what happens.
 *
 * @param props
 * @param props.capability the key of the capability about to run
 * @param props.payload    the payload, as it will be sent
 * @param props.effect     what the call changes, in a sentence
 * @param props.dryRun     what the dry run before it reported, when it had one
 * @param props.onConfirm  called when the person confirms
 * @param props.onCancel   called when the person cancels
 */
export function ConfirmCall( {
	capability,
	payload,
	effect,
	dryRun,
	onConfirm,
	onCancel,
}: {
	capability: string;
	payload: string;
	effect: string;
	dryRun: string | null;
	onConfirm: () => void;
	onCancel: () => void;
} ) {
	const heading = sprintf(
		/* translators: %s: the key of a capability. */
		__( 'Run %s?', 'joos' ),
		capability
	);

	return (
		<section
			className="joos-core-confirm"
			role="alertdialog"
			aria-label={ heading }
		>
			<h3>{ heading }</h3>
			<p className="joos-core-confirm__effect">{ effect }</p>
			{ dryRun !== null && (
				<p className="joos-core-confirm__dry-run">{ dryRun }</p>
			) }
			<pre className="joos-core-confirm__payload">{ payload }</pre>
			<Button variant="primary" isDestructive onClick={ onConfirm }>
				{ sprintf(
					/* translators: %s: the key of a capability. */
					__( 'Run %s', 'joos' ),
					capability
				) }
			</Button>
			<Button variant="tertiary" onClick={ onCancel }>
				{ __( 'Cancel', 'joos' ) }
			</Button>
		</section>
	);
}
