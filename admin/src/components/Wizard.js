import {
	createElement,
	Fragment,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { Button, Notice, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { errorMessage, formatNumber } from '../logic/format';
import { firstWizardStep } from '../logic/view';
import ConnectForm from './ConnectForm';
import ErrorNotice from './ErrorNotice';
import { SyncProgress, useSyncStatus } from './SyncPanel';
import WidgetPanel from './WidgetPanel';

const STEPS = [ 'connect', 'sync', 'widget' ];

/**
 * Step 2: the first sync starts by itself and shows its progress.
 *
 * @param {{onNext: Function}} props
 */
function FirstSync( { onNext } ) {
	const { status, setStatus, error, setError } = useSyncStatus();
	const started = useRef( false );

	useEffect( () => {
		if ( ! status || started.current ) {
			return;
		}

		started.current = true;

		// A run may already be going (a reload during the wizard): only follow it then.
		if ( ! status.running ) {
			api( '/sync', {} )
				.then( setStatus )
				.catch( ( failure ) =>
					setError(
						errorMessage(
							failure,
							__( 'Could not start the sync.', 'appinio-search' )
						)
					)
				);
		}
	}, [ status, setStatus, setError ] );

	if ( ! status ) {
		return error ? (
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>
		) : (
			<Spinner />
		);
	}

	return (
		<div className="appinio-stack">
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>
			<p>
				{ __(
					'The plugin sends your published products to Appinio. Appinio builds the AI search index from them. A large catalogue takes a few minutes; you can go on while it runs.',
					'appinio-search'
				) }
			</p>
			<SyncProgress status={ status } />
			<p className="appinio-wizard__count">
				{ sprintf(
					/* translators: 1: products sent, 2: published products. */
					__( '%1$s of %2$s products sent', 'appinio-search' ),
					formatNumber( status.synced ),
					formatNumber( status.published )
				) }
				{ typeof status.indexed === 'number' &&
					' · ' +
						sprintf(
							/* translators: %s: products in the search index. */
							__( '%s indexed', 'appinio-search' ),
							formatNumber( status.indexed )
						) }
			</p>
			<div className="appinio-actions">
				<Button
					__next40pxDefaultSize
					variant="primary"
					onClick={ onNext }
				>
					{ status.running
						? __( 'Continue while it runs', 'appinio-search' )
						: __( 'Continue', 'appinio-search' ) }
				</Button>
			</div>
		</div>
	);
}

/**
 * The first-run wizard: connect → first sync → widget.
 *
 * @param {Object}   props
 * @param {Object}   props.boot           Boot data.
 * @param {Object}   props.state          `{connected, onboarding}`.
 * @param {Object}   props.settings       Widget settings, or null before connect.
 * @param {Function} props.onConnected    Called with the verify answer.
 * @param {Function} props.onSaveSettings Saves a settings patch.
 * @param {Function} props.onFinish       Ends the wizard.
 */
export default function Wizard( {
	boot,
	state,
	settings,
	onConnected,
	onSaveSettings,
	onFinish,
} ) {
	const [ step, setStep ] = useState( firstWizardStep( state ) );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		if ( state.connected && step === 'connect' ) {
			setStep( 'sync' );
		}
	}, [ state.connected, step ] );

	const finish = async ( patch ) => {
		setError( null );

		try {
			await onSaveSettings( patch );
			await onFinish();
		} catch ( failure ) {
			setError(
				errorMessage(
					failure,
					__( 'Could not save the settings.', 'appinio-search' )
				)
			);
		}
	};

	const titles = {
		connect: __( 'Connect your store', 'appinio-search' ),
		sync: __( 'First sync', 'appinio-search' ),
		widget: __( 'Search widget', 'appinio-search' ),
	};

	return (
		<div className="appinio-wizard">
			<ol className="appinio-steps">
				{ STEPS.map( ( name, index ) => {
					const current = STEPS.indexOf( step );
					let stepClass = '';

					if ( index === current ) {
						stepClass = 'is-current';
					} else if ( index < current ) {
						stepClass = 'is-done';
					}

					return (
						<li
							key={ name }
							className={ stepClass }
							aria-current={
								index === current ? 'step' : undefined
							}
						>
							<span
								className="appinio-steps__number"
								aria-hidden="true"
							>
								{ index < current ? '✓' : index + 1 }
							</span>
							{ titles[ name ] }
						</li>
					);
				} ) }
			</ol>
			<section className="appinio-section">
				<div className="appinio-section__header">
					<h2 className="appinio-section__title">
						{ titles[ step ] }
					</h2>
				</div>
				<div className="appinio-stack">
					<ErrorNotice
						message={ error }
						onRemove={ () => setError( null ) }
					/>
					{ step === 'connect' && (
						<ConnectForm
							boot={ boot }
							onConnected={ onConnected }
						/>
					) }
					{ step === 'sync' && (
						<FirstSync onNext={ () => setStep( 'widget' ) } />
					) }
					{ step === 'widget' &&
						( settings ? (
							<Fragment>
								<Notice
									status="success"
									isDismissible={ false }
								>
									{ __(
										'Your store is connected. Choose how the search looks, then finish.',
										'appinio-search'
									) }
								</Notice>
								<WidgetPanel
									settings={ settings }
									onSave={ finish }
									saveLabel={ __(
										'Finish',
										'appinio-search'
									) }
									compact
								/>
							</Fragment>
						) : (
							<Spinner />
						) ) }
				</div>
			</section>
		</div>
	);
}
