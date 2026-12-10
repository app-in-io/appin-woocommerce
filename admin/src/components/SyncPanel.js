import {
	createElement,
	Fragment,
	useCallback,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { Button, Modal, Notice, ToggleControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { sentPercent, shouldPoll } from '../logic/sync';
import { errorMessage, formatNumber } from '../logic/format';

/** How often the app asks for the status while work is in progress (ms). */
const POLL_INTERVAL = 3000;

/**
 * Keep the sync status fresh: poll while a run or index jobs are in progress.
 * `run(path)` starts a bulk run through a REST route and keeps its answer as the status.
 *
 * @param {boolean} enabled Load and poll only when true (the store is connected).
 * @return {Object} `{status, setStatus, refresh, run, busy, error, setError}`.
 */
export function useSyncStatus( enabled = true ) {
	const [ status, setStatus ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const timer = useRef( null );

	const refresh = useCallback( async () => {
		try {
			setStatus( await api( '/status' ) );
		} catch ( failure ) {
			setError(
				errorMessage(
					failure,
					__( 'Could not load the sync status.', 'appinio-search' )
				)
			);
		}
	}, [] );

	const run = useCallback( async ( path ) => {
		setBusy( true );
		setError( null );

		try {
			setStatus( await api( path, {} ) );
		} catch ( failure ) {
			setError(
				errorMessage(
					failure,
					__( 'Could not start the operation.', 'appinio-search' )
				)
			);
		} finally {
			setBusy( false );
		}
	}, [] );

	useEffect( () => {
		if ( enabled ) {
			refresh();
		}
	}, [ enabled, refresh ] );

	useEffect( () => {
		clearTimeout( timer.current );

		if ( enabled && shouldPoll( status ) ) {
			timer.current = setTimeout( refresh, POLL_INTERVAL );
		}

		return () => clearTimeout( timer.current );
	}, [ enabled, status, refresh ] );

	return { status, setStatus, refresh, run, busy, error, setError };
}

/**
 * Progress bar for the products the plugin sent.
 *
 * @param {{status: Object}} props
 */
export function SyncProgress( { status } ) {
	const percent = sentPercent( status );

	return (
		<div
			className="appinio-progress"
			role="progressbar"
			aria-valuemin={ 0 }
			aria-valuemax={ 100 }
			aria-valuenow={ percent }
		>
			<div
				className="appinio-progress__bar"
				style={ { width: `${ percent }%` } }
			/>
		</div>
	);
}

/**
 * The counts behind the status line.
 *
 * @param {{status: Object}} props
 */
function SyncCounts( { status } ) {
	return (
		<table className="appinio-table">
			<tbody>
				<tr>
					<th>{ __( 'Published products', 'appinio-search' ) }</th>
					<td>{ formatNumber( status.published ) }</td>
				</tr>
				<tr>
					<th>{ __( 'Sent by the plugin', 'appinio-search' ) }</th>
					<td>{ formatNumber( status.synced ) }</td>
				</tr>
				<tr>
					<th>{ __( 'In the AI search', 'appinio-search' ) }</th>
					<td>
						{ typeof status.indexed === 'number'
							? formatNumber( status.indexed )
							: '—' }
						{ status.pending > 0 &&
							' ' +
								sprintf(
									/* translators: %s: number of products the search still takes in. */
									__( '(%s still coming)', 'appinio-search' ),
									formatNumber( status.pending )
								) }
					</td>
				</tr>
				<tr>
					<th>{ __( 'Last full sync', 'appinio-search' ) }</th>
					<td>
						{ status.last_sync || __( 'Never', 'appinio-search' ) }
					</td>
				</tr>
			</tbody>
		</table>
	);
}

/**
 * The Sync tab: the main action, the auto-sync switch, the counts and the rare actions.
 * The status line above the tabs says in one sentence how the search is.
 *
 * @param {{sync: Object, settings: Object, onSettingsChange: Function}} props
 */
export default function SyncPanel( { sync, settings, onSettingsChange } ) {
	const { status, busy } = sync;
	const [ confirm, setConfirm ] = useState( null );

	if ( ! status ) {
		return null;
	}

	const locked = busy || status.running;

	return (
		<div className="appinio-panel appinio-stack">
			<p className="description">
				{ __(
					'The plugin sends your published products to Appinio, so shoppers can find them with the AI search. Draft, private and trashed products are never sent.',
					'appinio-search'
				) }
			</p>
			{ status.running && (
				<Fragment>
					<p>
						{ status.operation === 'delete'
							? __(
									'Removing products from the AI search…',
									'appinio-search'
								)
							: sprintf(
									/* translators: 1: products sent, 2: published products. */
									__(
										'Sending products: %1$s of %2$s. Then the sync removes products that are not published.',
										'appinio-search'
									),
									formatNumber( status.synced ),
									formatNumber( status.published )
								) }
					</p>
					<SyncProgress status={ status } />
				</Fragment>
			) }
			{ status.delete_failed > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: number of products. */
						__(
							'%s products could not be removed from the AI search in the last run.',
							'appinio-search'
						),
						formatNumber( status.delete_failed )
					) }
				</Notice>
			) }
			<div className="appinio-choice">
				<Button
					__next40pxDefaultSize
					variant="primary"
					onClick={ () => sync.run( '/sync' ) }
					isBusy={ busy }
					disabled={ locked }
				>
					{ __( 'Sync all products', 'appinio-search' ) }
				</Button>
				<span className="description">
					{ __(
						'Sends all published products again. Use it after a large import, or when products are missing in the search.',
						'appinio-search'
					) }
				</span>
			</div>

			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Sync products automatically', 'appinio-search' ) }
				help={ __(
					'When on, a product is sent a few seconds after you create, change or delete it. Turn it off only while you run a large import, then run "Sync all products".',
					'appinio-search'
				) }
				checked={ Boolean( settings?.appinio_auto_sync ) }
				onChange={ ( value ) =>
					onSettingsChange( { appinio_auto_sync: value } )
				}
			/>

			<details className="appinio-details">
				<summary>{ __( 'Details', 'appinio-search' ) }</summary>
				<SyncCounts status={ status } />
			</details>

			<details className="appinio-details">
				<summary>{ __( 'Advanced', 'appinio-search' ) }</summary>
				<div className="appinio-choices">
					<div className="appinio-choice">
						<Button
							__next40pxDefaultSize
							variant="secondary"
							isDestructive
							onClick={ () => setConfirm( 'delete' ) }
							disabled={ locked }
						>
							{ __( 'Remove all products', 'appinio-search' ) }
						</Button>
						<span className="description">
							{ __(
								'Removes your products from the AI search, for example before you remove the plugin. Your store does not change.',
								'appinio-search'
							) }
						</span>
					</div>
				</div>
			</details>

			{ confirm === 'delete' && (
				<Modal
					title={ __(
						'Remove all products from the AI search?',
						'appinio-search'
					) }
					onRequestClose={ () => setConfirm( null ) }
				>
					<p>
						{ __(
							'The AI search finds no products until you sync again. Your store and its products do not change.',
							'appinio-search'
						) }
					</p>
					<div className="appinio-actions">
						<Button
							__next40pxDefaultSize
							variant="primary"
							isDestructive
							onClick={ () => {
								setConfirm( null );
								sync.run( '/sync/delete-all' );
							} }
						>
							{ __( 'Remove all products', 'appinio-search' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ () => setConfirm( null ) }
						>
							{ __( 'Cancel', 'appinio-search' ) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
