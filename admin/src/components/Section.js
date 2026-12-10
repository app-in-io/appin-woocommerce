import { createElement } from '@wordpress/element';
import { Card, CardBody, CardHeader } from '@wordpress/components';

/**
 * A white card with a heading, the way WooCommerce's own React settings pages group
 * options (WooCommerce → Settings → Payments).
 *
 * @param {Object} props
 * @param {string} props.title    Card heading.
 * @param {*}      props.children Content.
 */
export default function Section( { title, children } ) {
	return (
		<Card>
			<CardHeader>
				<h2 className="appinio-card__title">{ title }</h2>
			</CardHeader>
			<CardBody className="appinio-stack">{ children }</CardBody>
		</Card>
	);
}
