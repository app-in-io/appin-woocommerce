import {
	createElement,
	Fragment,
	useCallback,
	useEffect,
	useState,
} from '@wordpress/element';
import { Notice, Spinner, TabPanel } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { api } from './api';
import { errorMessage } from './logic/format';
import { initialTab, screenFor, TABS } from './logic/view';
import DashboardTab from './components/DashboardTab';
import ErrorNotice from './components/ErrorNotice';
import Section from './components/Section';
import SubscriptionTab from './components/SubscriptionTab';
import StatusLine from './components/StatusLine';
import SyncPanel, { useSyncStatus } from './components/SyncPanel';
import WidgetPanel from './components/WidgetPanel';
import Wizard from './components/Wizard';

/**
 * Put the open tab in the address, so a reload and the billing return URL open it again.
 *
 * @param {string} tab
 */
function rememberTab( tab ) {
	const url = new URL( window.location.href );

	url.searchParams.set( 'tab', tab );
	url.searchParams.delete( 'appinio_return' );
	window.history.replaceState( null, '', url.toString() );
}

/**
 * The admin app: the wizard while the store is not connected (or the first run is not
 * finished), else the tabs.
 *
 * @param {{boot: Object}} props
 */
export default function App( { boot } ) {
	const [ state, setState ] = useState( {
		connected: Boolean( boot.connected ),
		onboarding: Boolean( boot.onboarding ),
	} );
	const [ settings, setSettings ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const [ disconnected, setDisconnected ] = useState( false );
	const onTabs = screenFor( state ) !== 'wizard';
	// One poll for the status line, the Dashboard and the Sync settings tab.
	const sync = useSyncStatus( onTabs );

	const loadSettings = useCallback( async () => {
		try {
			setSettings( await api( '/settings' ) );
		} catch ( failure ) {
			setError(
				errorMessage(
					failure,
					__( 'Could not load the settings.', 'appinio-search' )
				)
			);
		}
	}, [] );

	useEffect( () => {
		if ( state.connected ) {
			loadSettings();
		}
	}, [ state.connected, loadSettings ] );

	const saveSettings = async ( patch ) => {
		setSettings( await api( '/settings', patch ) );
	};

	// Returns whether the settings were saved.
	const saveFromTab = async ( patch ) => {
		setError( null );
		setSaved( false );

		try {
			await saveSettings( patch );
			setSaved( true );

			return true;
		} catch ( failure ) {
			setError(
				errorMessage(
					failure,
					__( 'Could not save the settings.', 'appinio-search' )
				)
			);

			return false;
		}
	};

	if ( ! onTabs ) {
		return (
			<Fragment>
				{ disconnected && (
					<Notice
						status="info"
						onRemove={ () => setDisconnected( false ) }
					>
						{ __(
							'The store is disconnected. To connect it again, use the email address of the Appinio account: you get new keys, and your index and plan stay.',
							'appinio-search'
						) }
					</Notice>
				) }
				<Wizard
					boot={ disconnected ? { ...boot, pending: null } : boot }
					state={ state }
					settings={ settings }
					onConnected={ ( answer ) =>
						setState( {
							connected: true,
							onboarding: Boolean( answer.onboarding ),
						} )
					}
					onSaveSettings={ saveSettings }
					onFinish={ async () => {
						await api( '/onboarding/complete', {} );
						setState( { connected: true, onboarding: false } );
						rememberTab( 'dashboard' );
					} }
				/>
			</Fragment>
		);
	}

	const titles = {
		dashboard: __( 'Dashboard', 'appinio-search' ),
		sync: __( 'Sync settings', 'appinio-search' ),
		subscription: __( 'Plan & account', 'appinio-search' ),
		widget: __( 'Widget', 'appinio-search' ),
	};

	return (
		<Fragment>
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>
			{ saved && (
				<Notice status="success" onRemove={ () => setSaved( false ) }>
					{ __( 'Settings saved.', 'appinio-search' ) }
				</Notice>
			) }
			<ErrorNotice
				message={ sync.error }
				onRemove={ () => sync.setError( null ) }
			/>
			<StatusLine
				sync={ sync }
				storeUrl={ boot.storeUrl }
				onSettingsChange={ saveFromTab }
			/>
			<TabPanel
				className="appinio-tabs"
				initialTabName={ initialTab( boot.initialTab ) }
				onSelect={ rememberTab }
				tabs={ TABS.map( ( name ) => ( {
					name,
					title: titles[ name ],
				} ) ) }
			>
				{ ( tab ) => {
					if ( tab.name === 'subscription' ) {
						return (
							<SubscriptionTab
								boot={ boot }
								onDisconnected={ () => {
									setDisconnected( true );
									setSettings( null );
									setState( {
										connected: false,
										onboarding: false,
									} );
								} }
							/>
						);
					}

					if (
						! settings ||
						( [ 'dashboard', 'sync' ].includes( tab.name ) &&
							! sync.status )
					) {
						return <Spinner />;
					}

					if ( tab.name === 'dashboard' ) {
						return (
							<DashboardTab sync={ sync } settings={ settings } />
						);
					}

					if ( tab.name === 'widget' ) {
						return (
							<WidgetPanel
								settings={ settings }
								onSave={ saveFromTab }
								saveLabel={ __(
									'Save changes',
									'appinio-search'
								) }
							/>
						);
					}

					return (
						<Section
							title={ __( 'Sync settings', 'appinio-search' ) }
						>
							<SyncPanel
								sync={ sync }
								settings={ settings }
								onSettingsChange={ saveFromTab }
							/>
						</Section>
					);
				} }
			</TabPanel>
		</Fragment>
	);
}
