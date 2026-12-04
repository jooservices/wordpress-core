import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

document.body.appendChild(
	createElement(
		'p',
		{ className: 'joos-core-assets-ready' },
		__( 'Core asset pipeline is ready.', 'joos' )
	)
);
