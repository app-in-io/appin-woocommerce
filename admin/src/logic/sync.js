/**
 * Sync status from `GET /appinio/v1/status`.
 */

/**
 * Whether the app should ask for the status again soon: a run is in progress, or the
 * search backend still has index jobs in flight.
 *
 * @param {?Object} status
 * @return {boolean} Poll again.
 */
export function shouldPoll( status ) {
	return Boolean( status?.running ) || ( Number( status?.pending ) || 0 ) > 0;
}

/**
 * Share of published products the plugin has sent, in percent (0–100).
 *
 * @param {?Object} status
 * @return {number} Percent.
 */
export function sentPercent( status ) {
	const published = Number( status?.published ) || 0;

	if ( published === 0 ) {
		return status?.running ? 0 : 100;
	}

	return Math.min(
		100,
		Math.round( ( ( Number( status?.synced ) || 0 ) / published ) * 100 )
	);
}

/**
 * Why the index does not match what the store sent, or null.
 * `shortfall`: fewer products in the index than sent. `failed`: the last run failed.
 * While jobs are pending, a lower count is normal and not drift.
 *
 * @param {?Object} status
 * @return {?('shortfall'|'failed')} Kind.
 */
export function driftKind( status ) {
	if ( ! status?.drift ) {
		return null;
	}

	const indexed = status.indexed;

	return typeof indexed === 'number' &&
		indexed < ( Number( status.synced ) || 0 )
		? 'shortfall'
		: 'failed';
}

/**
 * One word for the state of the AI search on this store, for the status line.
 *
 * - `loading`: no status yet.
 * - `syncing`: a run is in progress or the search is still taking products in.
 * - `removing`: "Delete all" is in progress.
 * - `unknown`: the search backend did not answer.
 * - `problem`: the last indexing run failed, or the search holds fewer than were sent.
 * - `empty`: the store has no published products.
 * - `missing`: fewer products can be found than are published.
 * - `extra`: the search holds more products than the store publishes (old ones).
 * - `ok`: every published product can be found.
 *
 * @param {?Object} status `GET /status`.
 * @return {string} State.
 */
export function storeHealth( status ) {
	if ( ! status ) {
		return 'loading';
	}

	if ( status.running ) {
		return status.operation === 'delete' ? 'removing' : 'syncing';
	}

	if ( typeof status.indexed !== 'number' ) {
		return 'unknown';
	}

	if ( ( Number( status.pending ) || 0 ) > 0 ) {
		return 'syncing';
	}

	if ( driftKind( status ) ) {
		return 'problem';
	}

	const published = Number( status.published ) || 0;

	if ( published === 0 ) {
		return 'empty';
	}

	if ( status.indexed > published ) {
		return 'extra';
	}

	return status.indexed < published ? 'missing' : 'ok';
}

/**
 * Why the search holds more products than the store publishes, for the `extra` state.
 *
 * - `auto_sync_off`: auto-sync is off, so products unpublished or deleted since then
 *   stayed in the search.
 * - `not_cleaned`: no "Sync all products" removed the unpublished products yet.
 * - `unknown_products`: a sync removed them, so the rest are products the store no
 *   longer has. The plugin cannot know them; Appinio support can remove them.
 *
 * @param {?Object} status `GET /status`.
 * @return {('auto_sync_off'|'not_cleaned'|'unknown_products')} Cause.
 */
export function extraCause( status ) {
	if ( status?.auto_sync === false ) {
		return 'auto_sync_off';
	}

	return status?.cleaned ? 'unknown_products' : 'not_cleaned';
}
