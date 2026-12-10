import {
	createElement,
	Fragment,
	useEffect,
	useState,
} from '@wordpress/element';
import { Button, Modal, Notice, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api, goTo } from '../api';
import { ACTIVATING } from '../logic/billing';
import { SUPPORT_EMAIL } from '../boot';
import {
	errorMessage,
	formatDate,
	formatPrice,
	futureDate,
	isHttpsUrl,
} from '../logic/format';
import ErrorNotice from './ErrorNotice';

/**
 * Run a billing hand-off and follow its URL, or report it done.
 *
 * @param {string}   path     `/billing/checkout`, `/billing/portal` or `/billing/cancel`.
 * @param {Function} setBusy
 * @param {Function} setError
 * @param {Function} onDone   Called when the route answers `{done: true}`.
 */
async function handOff( path, setBusy, setError, onDone ) {
	setBusy( path );
	setError( null );

	try {
		const answer = await api( path, {} );

		if ( answer.url && isHttpsUrl( answer.url ) ) {
			goTo( answer.url );

			return;
		}

		onDone();
	} catch ( failure ) {
		setError(
			errorMessage(
				failure,
				__(
					'Could not reach the payment page. Please try again in a few minutes.',
					'appinio-search'
				)
			)
		);
	}

	setBusy( null );
}

/**
 * wp.org build: Stripe Checkout and the Stripe customer portal. The API decides which
 * actions the store may take (`account.actions`); the plugin only shows them.
 *
 * @param {{account: Object, onChanged: Function}} props
 */
function StripeBilling( { account, onChanged } ) {
	const [ busy, setBusy ] = useState( null );
	const [ error, setError ] = useState( null );
	const { actions = {}, upgrade, plan = {} } = account;
	const none =
		! actions.can_upgrade && ! actions.can_manage && ! actions.can_cancel;

	// The plan card says the payment is being applied; no billing action until it is.
	if ( plan.status === ACTIVATING ) {
		return null;
	}

	return (
		<Fragment>
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>
			{ actions.can_upgrade && upgrade && (
				<p>
					{ formatPrice( upgrade.price, upgrade.currency )
						? sprintf(
								/* translators: 1: plan name, 2: monthly price. */
								__(
									'%1$s: more searches and AI answers, %2$s a month. Stripe takes the payment and asks for your billing address and VAT number.',
									'appinio-search'
								),
								upgrade.label,
								formatPrice( upgrade.price, upgrade.currency )
							)
						: sprintf(
								/* translators: %s: plan name. */
								__(
									'%s: more searches and AI answers. Stripe takes the payment and asks for your billing address and VAT number.',
									'appinio-search'
								),
								upgrade.label
							) }
				</p>
			) }
			<div className="appinio-actions">
				{ actions.can_upgrade && (
					<Button
						__next40pxDefaultSize
						variant="primary"
						isBusy={ busy === '/billing/checkout' }
						disabled={ busy !== null }
						onClick={ () =>
							handOff(
								'/billing/checkout',
								setBusy,
								setError,
								onChanged
							)
						}
					>
						{ upgrade?.label
							? sprintf(
									/* translators: %s: plan name. */
									__( 'Upgrade to %s', 'appinio-search' ),
									upgrade.label
								)
							: __( 'Upgrade', 'appinio-search' ) }
					</Button>
				) }
				{ actions.can_manage && (
					<Button
						__next40pxDefaultSize
						variant="secondary"
						isBusy={ busy === '/billing/portal' }
						disabled={ busy !== null }
						onClick={ () =>
							handOff(
								'/billing/portal',
								setBusy,
								setError,
								onChanged
							)
						}
					>
						{ __(
							'Manage payment and invoices',
							'appinio-search'
						) }
					</Button>
				) }
				{ actions.can_cancel && (
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						isDestructive
						isBusy={ busy === '/billing/cancel' }
						disabled={ busy !== null }
						onClick={ () =>
							handOff(
								'/billing/cancel',
								setBusy,
								setError,
								onChanged
							)
						}
					>
						{ __( 'Cancel subscription', 'appinio-search' ) }
					</Button>
				) }
			</div>
			{ ( actions.can_manage || actions.can_cancel ) && (
				<p className="description">
					{ sprintf(
						/* translators: %s: support email address. */
						__(
							'Stripe opens in this tab. Your card, invoices and cancellation are there. A cancelled plan stays active until the end of the paid month. To change the billing address or VAT number, write to %s.',
							'appinio-search'
						),
						SUPPORT_EMAIL
					) }
				</p>
			) }
			{ none &&
				plan.source &&
				! [ 'none', 'stripe' ].includes( plan.source ) && (
					<p className="description">
						{ sprintf(
							/* translators: %s: support email address. */
							__(
								'Your plan is managed by Appinio support. Write to %s to change it.',
								'appinio-search'
							),
							SUPPORT_EMAIL
						) }
					</p>
				) }
		</Fragment>
	);
}

/**
 * Woo build: the WooCommerce.com subscription. WooCommerce.com takes the payment; the
 * plugin never links to billing outside it.
 *
 * @param {{onChanged: Function}} props
 */
function WooBilling( { onChanged } ) {
	const [ state, setState ] = useState( null );
	const [ busy, setBusy ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ confirmCancel, setConfirmCancel ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const load = async () => {
		try {
			setState( ( await api( '/billing' ) ).state );
		} catch ( failure ) {
			setError(
				errorMessage(
					failure,
					__(
						'Could not load your plan. Please reload the page in a moment.',
						'appinio-search'
					)
				)
			);
		}
	};

	useEffect( () => {
		load();
	}, [] );

	if ( ! state ) {
		return error ? (
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>
		) : (
			<Spinner />
		);
	}

	const contract = state.contract;

	const cancelled = () => {
		setConfirmCancel( false );
		setNotice(
			__(
				'Your subscription is canceled. Pro stays active until the end of the paid month.',
				'appinio-search'
			)
		);
		load();
		onChanged();
	};

	return (
		<Fragment>
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( null ) }>
					{ notice }
				</Notice>
			) }
			{ state.payment_pending && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Payment pending: WooCommerce.com is confirming your purchase. Reload this page in a minute.',
						'appinio-search'
					) }
				</Notice>
			) }
			{ futureDate( state.trial_ends_at ) && (
				<p>
					{ sprintf(
						/* translators: %s: date. */
						__( 'Trial ends %s.', 'appinio-search' ),
						formatDate( state.trial_ends_at )
					) }
				</p>
			) }
			{ contract?.status === 'active' && contract.next_payment_date && (
				<p>
					{ sprintf(
						/* translators: %s: date. */
						__(
							'Billed by WooCommerce.com. Next payment: %s.',
							'appinio-search'
						),
						formatDate( contract.next_payment_date )
					) }
				</p>
			) }
			{ contract?.status === 'paused' && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'WooCommerce.com could not take the last payment and will try again. Check your payment method on WooCommerce.com.',
						'appinio-search'
					) }
				</Notice>
			) }
			{ contract?.status === 'canceled' && contract.end_date && (
				<p>
					{ sprintf(
						/* translators: %s: date. */
						__(
							'Canceled. Pro stays active until %s.',
							'appinio-search'
						),
						formatDate( contract.end_date )
					) }
				</p>
			) }
			{ state.can_subscribe && state.price && (
				<p>
					{ sprintf(
						/* translators: %s: monthly price in US dollars. */
						__(
							'Pro: more searches and up to 3 stores, %s a month, billed by WooCommerce.com.',
							'appinio-search'
						),
						formatPrice( state.price, 'USD' )
					) }
				</p>
			) }
			<div className="appinio-actions">
				{ state.can_subscribe && (
					<Button
						__next40pxDefaultSize
						variant="primary"
						isBusy={ busy === '/billing/checkout' }
						disabled={ busy !== null }
						onClick={ () =>
							handOff(
								'/billing/checkout',
								setBusy,
								setError,
								load
							)
						}
					>
						{ __( 'Upgrade to Pro', 'appinio-search' ) }
					</Button>
				) }
				{ state.can_cancel && (
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						isDestructive
						disabled={ busy !== null }
						onClick={ () => setConfirmCancel( true ) }
					>
						{ __( 'Cancel subscription', 'appinio-search' ) }
					</Button>
				) }
			</div>
			{ confirmCancel && (
				<Modal
					title={ __(
						'Cancel your Pro subscription?',
						'appinio-search'
					) }
					onRequestClose={ () => setConfirmCancel( false ) }
				>
					<p>
						{ __(
							'Pro stays active until the end of the paid month. After that the store moves to the Free plan.',
							'appinio-search'
						) }
					</p>
					<div className="appinio-actions">
						<Button
							__next40pxDefaultSize
							variant="primary"
							isDestructive
							isBusy={ busy === '/billing/cancel' }
							disabled={ busy !== null }
							onClick={ () =>
								handOff(
									'/billing/cancel',
									setBusy,
									setError,
									cancelled
								)
							}
						>
							{ __( 'Cancel subscription', 'appinio-search' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ () => setConfirmCancel( false ) }
						>
							{ __( 'Keep Pro', 'appinio-search' ) }
						</Button>
					</div>
				</Modal>
			) }
		</Fragment>
	);
}

/**
 * Billing actions for this build.
 *
 * @param {{edition: string, account: Object, onChanged: Function}} props
 */
export default function BillingSection( { edition, account, onChanged } ) {
	return edition === 'woo' ? (
		<WooBilling onChanged={ onChanged } />
	) : (
		<StripeBilling account={ account } onChanged={ onChanged } />
	);
}
