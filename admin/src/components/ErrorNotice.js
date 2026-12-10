import { createElement } from '@wordpress/element';
import { Notice } from '@wordpress/components';

/**
 * An error the merchant can close. Renders nothing without a message.
 *
 * @param {{message: ?string, onRemove: Function}} props
 */
export default function ErrorNotice( { message, onRemove } ) {
	if ( ! message ) {
		return null;
	}

	return (
		<Notice status="error" onRemove={ onRemove } className="appinio-notice">
			{ message }
		</Notice>
	);
}
