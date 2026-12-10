import {
	createElement,
	createInterpolateElement,
	useCallback,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import {
	Button,
	Card,
	CardBody,
	CardFooter,
	CardHeader,
	Modal,
	Notice,
	Spinner,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { ACTIVATING, ACTIVATION_POLL, activationStep } from '../logic/billing';
import { SUPPORT_EMAIL } from '../boot';
import {
	errorMessage,
	formatDate,
	formatNumber,
	futureDate,
	maskSecret,
} from '../logic/format';
import BillingSection from './BillingSection';
import ConnectForm from './ConnectForm';
import ErrorNotice from './ErrorNotice';
import LlmSection from './LlmSection';
import UsageBars from './UsageBars';

/**
 * Plan status words, from the API's `plan.status`.
 *
 * @param {string} status
 * @return {string} Label.
 */
function statusLabel( status ) {
	switch ( status ) {
		case 'trialing':
			return __( 'Trial', 'appinio-search' );
		case 'active':
			return __( 'Active', 'appinio-search' );
		case 'past_due':
			return __( 'Payment failed', 'appinio-search' );
		case ACTIVATING:
			return __( 'Activating', 'appinio-search' );
		case 'canceling':
			return __(
				'Canceled, active until the end of the period',
				'appinio-search'
			);
		default:
			return '';
	}
}

/**
 * The "Plan & account" tab.
 *
 * @param {Object}   props
 * @param {Object}   props.boot           Boot data.
 * @param {Function} props.onDisconnected The store has no keys any more.
 */
export default function SubscriptionTab( { boot, onDisconnected } ) {
	const [ account, setAccount ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ reissue, setReissue ] = useState( false );
	const [ reissued, setReissued ] = useState( false );
	const [ confirmDisconnect, setConfirmDisconnect ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ activatingSince, setActivatingSince ] = useState( null );
	const [ polls, setPolls ] = useState( 0 );
	const [ activated, setActivated ] = useState( null );
	const [ cancelled, setCancelled ] = useState(
		boot.billingReturn === 'cancelled'
	);
	const previousStatus = useRef( null );

	const load = useCallback( async ( refresh = false ) => {
		try {
			setAccount(
				await api( refresh ? '/account?refresh=1' : '/account' )
			);
		} catch ( failure ) {
			setError(
				errorMessage(
					failure,
					__(
						'Could not load your account. Please reload the page in a moment.',
						'appinio-search'
					)
				)
			);
		}
	}, [] );

	useEffect( () => {
		// Back from a payment page: the plan may have changed, so skip the cache.
		load( Boolean( boot.returnedFromBilling ) );
	}, [ load, boot.returnedFromBilling ] );

	const status = account?.plan?.status;

	// Notice when the plan starts and stops activating after a paid checkout.
	useEffect( () => {
		if ( status === ACTIVATING ) {
			setActivatingSince( ( since ) => since ?? Date.now() );
		} else if ( previousStatus.current === ACTIVATING && status ) {
			setActivatingSince( null );
			setActivated( account.plan.label ?? '' );
		}

		previousStatus.current = status;
	}, [ status, account ] );

	// While the plan activates, read the account again (no cache) every few seconds.
	useEffect( () => {
		if (
			activatingSince === null ||
			activationStep( status, activatingSince, Date.now() ) !== 'poll'
		) {
			return undefined;
		}

		const timer = setTimeout(
			() => load( true ).finally( () => setPolls( ( n ) => n + 1 ) ),
			ACTIVATION_POLL
		);

		return () => clearTimeout( timer );
	}, [ status, activatingSince, polls, load ] );

	const disconnect = async () => {
		setBusy( true );
		setError( null );

		try {
			await api( '/disconnect', {} );
			onDisconnected();
		} catch ( failure ) {
			setConfirmDisconnect( false );
			setError(
				errorMessage(
					failure,
					__(
						'Could not disconnect the store. Please try again.',
						'appinio-search'
					)
				)
			);
		} finally {
			setBusy( false );
		}
	};

	if ( ! account ) {
		return error ? (
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>
		) : (
			<Spinner />
		);
	}

	const { plan = {}, keys = {}, usage, byok } = account;
	const info = account.account ?? {};
	const trialEnds = futureDate( plan.trial_ends_at );
	const activation =
		activatingSince === null
			? 'none'
			: activationStep( plan.status, activatingSince, Date.now() );
	const supportLink = {
		// createInterpolateElement puts the address inside the link.
		// eslint-disable-next-line jsx-a11y/anchor-has-content
		a: <a href={ `mailto:${ SUPPORT_EMAIL }` } />,
	};

	return (
		<div className="appinio-panel appinio-cards">
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>

			<Card>
				<CardHeader>
					<h2 className="appinio-card__title">
						{ __( 'Your plan', 'appinio-search' ) }
					</h2>
				</CardHeader>
				<CardBody className="appinio-stack">
					<div className="appinio-plan">
						<span className="appinio-plan__name">
							{ plan.label ?? '—' }
						</span>
						{ statusLabel( plan.status ) && (
							<span
								className={ `appinio-badge appinio-badge--${ plan.status }` }
							>
								{ statusLabel( plan.status ) }
							</span>
						) }
					</div>
					{ cancelled && (
						<Notice
							status="info"
							onRemove={ () => setCancelled( false ) }
						>
							{ __(
								'Checkout was cancelled. Nothing was charged.',
								'appinio-search'
							) }
						</Notice>
					) }
					{ activation === 'poll' && (
						<Notice status="info" isDismissible={ false }>
							<span className="appinio-activating">
								<Spinner />
								{ __(
									'Payment received. Your plan is being activated. This usually takes a few seconds.',
									'appinio-search'
								) }
							</span>
						</Notice>
					) }
					{ activation === 'timeout' && (
						<Notice status="warning" isDismissible={ false }>
							{ createInterpolateElement(
								sprintf(
									/* translators: %s: support email address. */
									__(
										'The activation takes longer than usual. Reload this page later, or write to <a>%s</a>.',
										'appinio-search'
									),
									SUPPORT_EMAIL
								),
								supportLink
							) }
						</Notice>
					) }
					{ activated !== null && (
						<Notice
							status="success"
							onRemove={ () => setActivated( null ) }
						>
							{ sprintf(
								/* translators: %s: plan name. */
								__(
									'Payment done. Your %s plan is active.',
									'appinio-search'
								),
								activated
							) }
						</Notice>
					) }
					{ typeof usage?.requests?.limit === 'number' && (
						<p>
							{ sprintf(
								/* translators: %s: number of searches. */
								__(
									'Includes %s searches a month. When all are used, the AI search can stop until the counts start again.',
									'appinio-search'
								),
								formatNumber( usage.requests.limit )
							) }
						</p>
					) }
					{ plan.status === 'past_due' && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'The last payment failed. Update your payment method to keep the plan.',
								'appinio-search'
							) }
						</Notice>
					) }
					{ trialEnds && (
						<p>
							{ sprintf(
								/* translators: %s: date. */
								__( 'Trial ends %s.', 'appinio-search' ),
								formatDate( trialEnds )
							) }
						</p>
					) }
					<BillingSection
						edition={ boot.edition }
						account={ account }
						onChanged={ () => load( true ) }
					/>
				</CardBody>
			</Card>

			<Card>
				<CardHeader>
					<h2 className="appinio-card__title">
						{ __( 'Usage this period', 'appinio-search' ) }
					</h2>
				</CardHeader>
				<CardBody>
					<UsageBars usage={ usage } byok={ byok } />
				</CardBody>
			</Card>

			<Card>
				<CardHeader>
					<h2 className="appinio-card__title">
						{ __( 'Advanced', 'appinio-search' ) }
					</h2>
				</CardHeader>
				<CardBody className="appinio-stack">
					<p className="description">
						{ __(
							'Most stores never change these settings.',
							'appinio-search'
						) }
					</p>
					<details
						className="appinio-details"
						open={ Boolean( byok ) }
					>
						<summary>
							{ __( 'AI provider', 'appinio-search' ) }
						</summary>
						<LlmSection onChanged={ () => load( true ) } />
					</details>
					<details className="appinio-details" open={ reissue }>
						<summary>
							{ __( 'Account & keys', 'appinio-search' ) }
						</summary>
						{ reissued && (
							<Notice
								status="success"
								onRemove={ () => setReissued( false ) }
							>
								{ __(
									'New keys are saved. The old keys no longer work.',
									'appinio-search'
								) }
							</Notice>
						) }
						<p className="description">
							{ __(
								'The plugin already uses these keys. You do not need to copy or enter them anywhere.',
								'appinio-search'
							) }
						</p>
						<table className="appinio-table">
							<tbody>
								<tr>
									<th>
										{ __(
											'Account email',
											'appinio-search'
										) }
									</th>
									<td>{ info.email || '—' }</td>
								</tr>
								<tr>
									<th>
										{ __(
											'Store domain',
											'appinio-search'
										) }
									</th>
									<td>{ info.domain || '—' }</td>
								</tr>
								<tr>
									<th>
										{ __(
											'Connected since',
											'appinio-search'
										) }
									</th>
									<td>
										{ formatDate( info.connected_at ) ||
											'—' }
									</td>
								</tr>
								<tr>
									<th>
										{ __( 'Public key', 'appinio-search' ) }
									</th>
									<td>
										<code>{ keys.public_key || '—' }</code>
									</td>
								</tr>
								<tr>
									<th>
										{ __( 'Secret key', 'appinio-search' ) }
									</th>
									<td>
										<code>
											{ maskSecret(
												keys.secret_key_prefix
											) || '—' }
										</code>
									</td>
								</tr>
							</tbody>
						</table>

						{ reissue ? (
							<ConnectForm
								boot={ { ...boot, pending: null } }
								reissue
								onCancel={ () => setReissue( false ) }
								onConnected={ () => {
									setReissue( false );
									setReissued( true );
									load( true );
								} }
							/>
						) : (
							<div className="appinio-choices">
								<div className="appinio-choice">
									<Button
										__next40pxDefaultSize
										variant="secondary"
										onClick={ () => setReissue( true ) }
									>
										{ __(
											'Issue new keys',
											'appinio-search'
										) }
									</Button>
									<span className="description">
										{ __(
											'Replaces both keys after a code to the account email. Use it when a key may have leaked.',
											'appinio-search'
										) }
									</span>
								</div>
								<div className="appinio-choice">
									<Button
										__next40pxDefaultSize
										variant="secondary"
										isDestructive
										onClick={ () =>
											setConfirmDisconnect( true )
										}
									>
										{ __(
											'Disconnect store',
											'appinio-search'
										) }
									</Button>
									<span className="description">
										{ __(
											'Stops sync and search on this store. Your index and plan stay.',
											'appinio-search'
										) }
									</span>
								</div>
							</div>
						) }
					</details>
				</CardBody>
				<CardFooter>
					<span className="description">
						{ createInterpolateElement(
							sprintf(
								/* translators: %s: support email address. */
								__(
									'Questions? Write to <a>%s</a>.',
									'appinio-search'
								),
								SUPPORT_EMAIL
							),
							supportLink
						) }
					</span>
				</CardFooter>
			</Card>

			{ confirmDisconnect && (
				<Modal
					title={ __( 'Disconnect this store?', 'appinio-search' ) }
					onRequestClose={ () => setConfirmDisconnect( false ) }
				>
					<p>
						{ __(
							'Appinio revokes the keys of this store. Products stop syncing and the search widget stops working. Your index, plan and settings stay. To connect again, use the email address of the account.',
							'appinio-search'
						) }
					</p>
					<div className="appinio-actions">
						<Button
							__next40pxDefaultSize
							variant="primary"
							isDestructive
							onClick={ disconnect }
							isBusy={ busy }
							disabled={ busy }
						>
							{ __( 'Disconnect store', 'appinio-search' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ () => setConfirmDisconnect( false ) }
							disabled={ busy }
						>
							{ __( 'Cancel', 'appinio-search' ) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
