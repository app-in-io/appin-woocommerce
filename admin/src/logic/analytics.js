/**
 * The search analytics of the Dashboard: periods and number formats.
 */

/** The periods the API offers, in days. */
export const PERIODS = [ 7, 30, 90 ];

export const DEFAULT_DAYS = 30;

/**
 * A period the API offers; the default for anything else.
 *
 * @param {*} days
 * @return {number} Days.
 */
export function periodDays( days ) {
	const value = Number( days );

	return PERIODS.includes( value ) ? value : DEFAULT_DAYS;
}

/**
 * The REST path for the analytics of a period.
 *
 * @param {number} days
 * @return {string} Path.
 */
export function analyticsPath( days ) {
	return `/analytics?days=${ periodDays( days ) }`;
}

/**
 * A share (0.667) as a percent with up to one decimal in the browser's locale ("66.7%" in
 * English, "66,7 %" in German), or a dash without one.
 *
 * @param {?number} rate
 * @return {string} Percent.
 */
export function formatRate( rate ) {
	if ( typeof rate !== 'number' || Number.isNaN( rate ) ) {
		return '—';
	}

	return new Intl.NumberFormat( undefined, {
		style: 'percent',
		maximumFractionDigits: 1,
	} ).format( rate );
}

/**
 * Whether the period holds no search at all, so the tab shows the empty state.
 *
 * @param {?Object} analytics The API answer.
 * @return {boolean} No searches.
 */
export function hasNoSearches( analytics ) {
	return ! analytics || ! analytics.searches;
}

/**
 * The change of a count against the period before, in whole percent. Null when there is
 * nothing to compare with: the period before had no searches, the count was zero then (a
 * growth from zero has no percent), or the period is older than the logs the API keeps.
 *
 * @param {number}  current          The count now.
 * @param {?number} previous         The same count in the period before.
 * @param {?number} previousSearches All searches in the period before.
 * @return {?number} Percent, e.g. 25 or -10.
 */
export function trendPercent( current, previous, previousSearches ) {
	if ( ! previousSearches || ! previous ) {
		return null;
	}

	return Math.round( ( ( ( current ?? 0 ) - previous ) / previous ) * 100 );
}

/**
 * The tone of a trend: good news up, said plainly down, none without a comparison.
 *
 * @param {?number} percent From trendPercent().
 * @return {?string} 'up', 'down', 'flat' or null.
 */
export function trendTone( percent ) {
	if ( typeof percent !== 'number' ) {
		return null;
	}

	if ( percent > 0 ) {
		return 'up';
	}

	return percent < 0 ? 'down' : 'flat';
}

/** The products the AI search window shows at most (the widget's default `limit`). */
export const WINDOW_LIMIT = 6;

/** The products the results page asks the AI search for at most. */
export const RESULTS_PAGE_LIMIT = 100;

/**
 * How many products the AI search found for a query. The results page asks for up to 100, so
 * its count wins. A query nobody opened on the results page has the window count only: the
 * most products one search showed. Below the window limit that is all the products; at a limit
 * there can be more.
 *
 * @param {{avg_results: number, max_results: ?number, results_page_results: ?number}} row
 * @return {{count: number, more: boolean}} The count, and whether there can be more.
 */
export function aiFound( row ) {
	if ( typeof row?.results_page_results === 'number' ) {
		return {
			count: Math.min( row.results_page_results, RESULTS_PAGE_LIMIT ),
			more: row.results_page_results >= RESULTS_PAGE_LIMIT,
		};
	}

	const shown = row?.max_results ?? row?.avg_results ?? 0;

	return shown >= WINDOW_LIMIT
		? { count: WINDOW_LIMIT, more: true }
		: { count: shown, more: false };
}

/**
 * The dates of a period ("Nov 14, 2026 – Dec 14, 2026" in English), in the browser's locale.
 *
 * @param {?string} from ISO date of the start.
 * @param {?string} to   ISO date of the end.
 * @return {?string} The dates, or null when one is missing or not a date.
 */
export function formatPeriod( from, to ) {
	const start = new Date( from ?? '' );
	const end = new Date( to ?? '' );

	if ( Number.isNaN( start.getTime() ) || Number.isNaN( end.getTime() ) ) {
		return null;
	}

	const format = new Intl.DateTimeFormat( undefined, {
		dateStyle: 'medium',
	} );

	return `${ format.format( start ) } – ${ format.format( end ) }`;
}

/**
 * The searches in the AI search window: the base of a click-through rate, because only the
 * window records clicks. An API before `window_searches` counted the window only, so its
 * `searches` is the same number.
 *
 * @param {?{searches: number, window_searches: ?number}} counts The answer or a query row.
 * @return {number} Searches in the window.
 */
export function windowSearches( counts ) {
	return counts?.window_searches ?? counts?.searches ?? 0;
}

/**
 * The share of the window searches of a query with at least one click on a product: the same
 * rule as the click-through rate of the whole period.
 *
 * @param {{searches: number, window_searches: ?number, searches_with_click: number}} row
 * @return {?number} Share, or null without window searches.
 */
export function clickRate( row ) {
	const searches = windowSearches( row );

	if ( ! searches ) {
		return null;
	}

	return ( row.searches_with_click ?? 0 ) / searches;
}

/**
 * The share of searches that found products.
 *
 * @param {?Object} analytics The API answer.
 * @return {?number} Share, or null without searches.
 */
export function foundShare( analytics ) {
	if ( ! analytics?.searches ) {
		return null;
	}

	return 1 - ( analytics.zero_result_searches ?? 0 ) / analytics.searches;
}
