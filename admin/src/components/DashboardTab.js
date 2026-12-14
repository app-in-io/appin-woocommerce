import { createElement, useEffect, useState } from '@wordpress/element';
import { Button, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { errorMessage, formatNumber } from '../logic/format';
import Section from './Section';
import SearchAnalytics from './SearchAnalytics';
import { SyncRunning } from './SyncPanel';
import UsageBars from './UsageBars';

/** The Sync settings tab. A link: the tab panel cannot be switched from outside. */
const SYNC_SETTINGS_URL = 'admin.php?page=appinio-search&tab=sync';

/**
 * The searches of the current period against the plan's allowance. The AI tokens and the plan
 * details stay on the Plan & account tab. Reads the account (the plugin caches it for an hour).
 */
function UsageSummary() {
	const [ account, setAccount ] = useState( null );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		let current = true;

		api( '/account' )
			.then( ( answer ) => current && setAccount( answer ) )
			.catch(
				( failure ) =>
					current &&
					setError(
						errorMessage(
							failure,
							__( 'Could not load the usage.', 'appinio-search' )
						)
					)
			);

		return () => {
			current = false;
		};
	}, [] );

	return (
		<Section title={ __( 'Usage this period', 'appinio-search' ) }>
			{ error && (
				<p className="appinio-section__description">{ error }</p>
			) }
			{ ! error && ! account && <Spinner /> }
			{ account && (
				<div className="appinio-stack">
					{ account.plan?.label && (
						<p className="appinio-section__description">
							{ sprintf(
								/* translators: %s: plan name, e.g. "Free". */
								__( 'Plan: %s', 'appinio-search' ),
								account.plan.label
							) }
						</p>
					) }
					<UsageBars
						usage={ account.usage }
						byok={ account.byok }
						searchesOnly
					/>
				</div>
			) }
		</Section>
	);
}

/**
 * The product sync at a glance: how many products shoppers can find, how many the store
 * has, when the last full sync ran, and whether products sync on their own.
 *
 * @param {{sync: Object, settings: Object}} props
 */
function SyncSummary( { sync, settings } ) {
	const { status, busy } = sync;
	const indexed =
		typeof status.indexed === 'number'
			? formatNumber( status.indexed )
			: '—';

	return (
		<Section title={ __( 'Product sync', 'appinio-search' ) }>
			<div className="appinio-figures">
				<div className="appinio-figure">
					<span className="appinio-figure__label">
						{ __( 'In the AI search', 'appinio-search' ) }
					</span>
					<strong className="appinio-tile__value">{ indexed }</strong>
					{ status.pending > 0 && (
						<span className="description">
							{ sprintf(
								/* translators: %s: number of products the search still takes in. */
								__( '(%s still coming)', 'appinio-search' ),
								formatNumber( status.pending )
							) }
						</span>
					) }
				</div>
				<div className="appinio-figure">
					<span className="appinio-figure__label">
						{ __( 'Published products', 'appinio-search' ) }
					</span>
					<strong className="appinio-tile__value">
						{ formatNumber( status.published ) }
					</strong>
				</div>
			</div>
			<p className="appinio-section__description">
				{ sprintf(
					/* translators: %s: date and time of the last full sync, or "Never". */
					__( 'Last full sync: %s.', 'appinio-search' ),
					status.last_sync || __( 'Never', 'appinio-search' )
				) }{ ' ' }
				{ settings?.appinio_auto_sync
					? __( 'Automatic sync: on.', 'appinio-search' )
					: __( 'Automatic sync: off.', 'appinio-search' ) }
			</p>
			{ status.running && <SyncRunning status={ status } /> }
			<div className="appinio-actions">
				<Button
					__next40pxDefaultSize
					variant="primary"
					onClick={ () => sync.run( '/sync' ) }
					isBusy={ busy }
					disabled={ busy || status.running }
				>
					{ __( 'Sync all products', 'appinio-search' ) }
				</Button>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					href={ SYNC_SETTINGS_URL }
				>
					{ __( 'Sync settings', 'appinio-search' ) }
				</Button>
			</div>
		</Section>
	);
}

/**
 * The Dashboard tab: the search analytics first, then the product sync and the usage side by
 * side.
 *
 * @param {{sync: Object, settings: Object}} props
 */
export default function DashboardTab( { sync, settings } ) {
	return (
		<div className="appinio-stack">
			<SearchAnalytics />
			<div className="appinio-columns">
				<SyncSummary sync={ sync } settings={ settings } />
				<UsageSummary />
			</div>
		</div>
	);
}
