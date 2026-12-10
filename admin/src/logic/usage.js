/**
 * Usage of the monthly allowance. A `null` limit means unlimited (for example AI tokens
 * with the store's own key).
 */

/** From this share of an allowance the plugin warns. Same value as PHP QuotaNotice::WARNING. */
export const WARNING_RATIO = 0.8;

/**
 * Used share of one allowance, from 0 to 1 (more when over), or null when unlimited.
 *
 * @param {?{used: number, limit: ?number}} meter
 * @return {?number} Share of the limit.
 */
export function usageRatio( meter ) {
	if ( ! meter || typeof meter.limit !== 'number' || meter.limit <= 0 ) {
		return null;
	}

	return ( Number( meter.used ) || 0 ) / meter.limit;
}

/**
 * Width of a usage bar in percent, from 0 to 100.
 *
 * @param {?{used: number, limit: ?number}} meter
 * @return {number} Percent.
 */
export function usagePercent( meter ) {
	const ratio = usageRatio( meter );

	return ratio === null ? 0 : Math.min( 100, Math.round( ratio * 100 ) );
}

/**
 * `full` at 100% of any limited allowance, `warning` from 80%, else `ok`.
 *
 * @param {?Object} usage The account payload's `usage`.
 * @return {'ok'|'warning'|'full'} Level.
 */
export function quotaLevel( usage ) {
	const ratios = [ usage?.requests, usage?.tokens ]
		.map( usageRatio )
		.filter( ( ratio ) => ratio !== null );
	const highest = ratios.length ? Math.max( ...ratios ) : 0;

	if ( highest >= 1 ) {
		return 'full';
	}

	return highest >= WARNING_RATIO ? 'warning' : 'ok';
}
