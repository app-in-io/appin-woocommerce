import {
	createElement,
	createInterpolateElement,
	useEffect,
	useState,
} from '@wordpress/element';
import {
	Button,
	CheckboxControl,
	ExternalLink,
	Notice,
	TextControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { SITE_URL, SUPPORT_EMAIL } from '../boot';
import { errorMessage } from '../logic/format';
import ErrorNotice from './ErrorNotice';

/**
 * Connect the store with an email code, or with a pasted secret key.
 *
 * The same code flow registers a new store and reconnects a registered one: for a
 * registered store only the owner's email gets a code, and the answer never says whose
 * email it is. `reissue` shows it as "Issue new keys" on a connected store.
 *
 * @param {Object}   props
 * @param {Object}   props.boot        Boot data.
 * @param {Function} props.onConnected Called with the verify answer `{created, onboarding}`.
 * @param {boolean}  props.reissue     A connected store asks for a new key pair.
 * @param {Function} props.onCancel    Closes the form (reissue only).
 */
export default function ConnectForm( {
	boot,
	onConnected,
	reissue = false,
	onCancel,
} ) {
	const [ mode, setMode ] = useState( boot.pending ? 'code' : 'email' );
	const [ email, setEmail ] = useState(
		boot.pending?.email ?? boot.email ?? ''
	);
	const [ name, setName ] = useState( boot.storeName ?? '' );
	const [ consent, setConsent ] = useState( false );
	const [ code, setCode ] = useState( '' );
	const [ secret, setSecret ] = useState( '' );
	const [ resendIn, setResendIn ] = useState( boot.pending?.resend_in ?? 0 );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		if ( resendIn <= 0 ) {
			return undefined;
		}

		const timer = setTimeout( () => setResendIn( resendIn - 1 ), 1000 );

		return () => clearTimeout( timer );
	}, [ resendIn ] );

	const run = async ( task ) => {
		setBusy( true );
		setError( null );

		try {
			await task();
		} catch ( failure ) {
			setError(
				errorMessage(
					failure,
					__(
						'Something went wrong. Please try again.',
						'appinio-search'
					)
				)
			);
		} finally {
			setBusy( false );
		}
	};

	const requestCode = () =>
		run( async () => {
			const answer = await api( '/connect/request-otp', {
				email,
				name,
				consent,
			} );

			setEmail( answer.email );
			setResendIn( answer.resend_in ?? 0 );
			setMode( 'code' );
		} );

	const verify = () =>
		run( async () => {
			onConnected( await api( '/connect/verify', { code } ) );
		} );

	const startOver = () =>
		run( async () => {
			await api( '/connect/reset', {} );
			setCode( '' );
			setMode( 'email' );
		} );

	const pasteKey = () =>
		run( async () => {
			onConnected( await api( '/connect/key', { secret_key: secret } ) );
		} );

	const policy = ( path ) => <ExternalLink href={ SITE_URL + path } />;

	return (
		<div className="appinio-connect">
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>

			{ mode === 'email' && (
				<div className="appinio-stack">
					{ ! reissue && (
						<p className="appinio-lead">
							{ __(
								'Appinio adds an AI search to your store. Shoppers describe what they need in their own words, and the search finds the right products.',
								'appinio-search'
							) }
						</p>
					) }
					<p>
						{ reissue
							? __(
									'Enter the email address of the Appinio account that owns this store. We send it a code. The code gives this store a new key pair, and the old keys stop working.',
									'appinio-search'
								)
							: __(
									'To start, enter your email address. We send you a 6-digit code. A new store gets a free Appinio account.',
									'appinio-search'
								) }
					</p>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Email', 'appinio-search' ) }
						type="email"
						value={ email }
						onChange={ setEmail }
						autoComplete="email"
					/>
					{ ! reissue && (
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Store name', 'appinio-search' ) }
							help={ __(
								'The name of your shop. It helps you find this store in your Appinio account.',
								'appinio-search'
							) }
							value={ name }
							onChange={ setName }
						/>
					) }
					<CheckboxControl
						__nextHasNoMarginBottom
						checked={ consent }
						onChange={ setConsent }
						label={ createInterpolateElement(
							__(
								'I agree to the <terms>Terms of Service</terms>, <privacy>Privacy Policy</privacy>, <dpa>Data Processing Agreement</dpa> and <woo>WooCommerce Service Terms</woo>.',
								'appinio-search'
							),
							{
								terms: policy( '/terms' ),
								privacy: policy( '/privacy' ),
								dpa: policy( '/dpa' ),
								woo: policy( '/woocommerce/eula' ),
							}
						) }
					/>
					<div className="appinio-actions">
						<Button
							__next40pxDefaultSize
							variant="primary"
							onClick={ requestCode }
							isBusy={ busy }
							disabled={ busy || ! email || ! consent }
						>
							{ __( 'Send code', 'appinio-search' ) }
						</Button>
						{ reissue && (
							<Button
								__next40pxDefaultSize
								variant="tertiary"
								onClick={ onCancel }
								disabled={ busy }
							>
								{ __( 'Cancel', 'appinio-search' ) }
							</Button>
						) }
					</div>
					{ ! consent && (
						<p className="description">
							{ __(
								'To send the code, agree to the terms above.',
								'appinio-search'
							) }
						</p>
					) }
					{ ! reissue && (
						<p className="description">
							{ __(
								'Did Appinio support give you a secret key?',
								'appinio-search'
							) }{ ' ' }
							<Button
								variant="link"
								onClick={ () => setMode( 'key' ) }
								disabled={ busy }
							>
								{ __( 'Enter the key', 'appinio-search' ) }
							</Button>
						</p>
					) }
				</div>
			) }

			{ mode === 'code' && (
				<div className="appinio-stack">
					<Notice status="info" isDismissible={ false }>
						{ sprintf(
							/* translators: 1: email address, 2: support email address. */
							__(
								'We sent a 6-digit code to %1$s. If this store was registered before, only the address it was registered with gets a code. No code after a few minutes? Check the spam folder, use the address you registered with, or write to %2$s.',
								'appinio-search'
							),
							email,
							SUPPORT_EMAIL
						) }
					</Notice>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Verification code', 'appinio-search' ) }
						value={ code }
						onChange={ setCode }
						inputMode="numeric"
						autoComplete="one-time-code"
						maxLength={ 6 }
					/>
					<div className="appinio-actions">
						<Button
							__next40pxDefaultSize
							variant="primary"
							onClick={ verify }
							isBusy={ busy }
							disabled={ busy || code.length < 6 }
						>
							{ __( 'Verify & connect', 'appinio-search' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="secondary"
							onClick={ requestCode }
							disabled={ busy || resendIn > 0 || ! consent }
						>
							{ resendIn > 0
								? sprintf(
										/* translators: %d: seconds until a new code can be requested. */
										__(
											'Resend code (%d s)',
											'appinio-search'
										),
										resendIn
									)
								: __( 'Resend code', 'appinio-search' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="link"
							onClick={ startOver }
							disabled={ busy }
						>
							{ __(
								'Change email / start over',
								'appinio-search'
							) }
						</Button>
					</div>
					{ ! consent && resendIn <= 0 && (
						<p className="description">
							{ __(
								'To resend the code, start over and agree to the terms again.',
								'appinio-search'
							) }
						</p>
					) }
				</div>
			) }

			{ mode === 'key' && (
				<div className="appinio-stack">
					<p>
						{ __(
							'Paste the secret key of this store. It starts with "sk_". You find it in the Appinio dashboard under Sites > API Keys. The public key is filled in for you.',
							'appinio-search'
						) }
					</p>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Secret key', 'appinio-search' ) }
						type="password"
						value={ secret }
						onChange={ setSecret }
						autoComplete="off"
					/>
					<div className="appinio-actions">
						<Button
							__next40pxDefaultSize
							variant="primary"
							onClick={ pasteKey }
							isBusy={ busy }
							disabled={ busy || ! secret }
						>
							{ __( 'Connect', 'appinio-search' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="link"
							onClick={ () => setMode( 'email' ) }
							disabled={ busy }
						>
							{ __(
								'Connect with an email code instead',
								'appinio-search'
							) }
						</Button>
					</div>
				</div>
			) }
		</div>
	);
}
