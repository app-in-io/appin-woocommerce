/**
 * Display helpers that need no translation.
 */

/**
 * A date in the admin's locale, or '' for an empty or invalid value.
 *
 * @param {?string} iso ISO 8601.
 * @return {string} Date.
 */
export function formatDate( iso ) {
	if ( ! iso ) {
		return '';
	}

	const date = new Date( iso );

	return Number.isNaN( date.getTime() )
		? ''
		: date.toLocaleDateString( undefined, {
				year: 'numeric',
				month: 'long',
				day: 'numeric',
			} );
}

/**
 * A price such as "€29" or "CHF 29.50", or '' without an amount.
 *
 * @param {?number} amount
 * @param {?string} currency ISO 4217.
 * @return {string} Price.
 */
export function formatPrice( amount, currency ) {
	if ( typeof amount !== 'number' || amount <= 0 || ! currency ) {
		return '';
	}

	try {
		return new Intl.NumberFormat( undefined, {
			style: 'currency',
			currency,
			minimumFractionDigits: Number.isInteger( amount ) ? 0 : 2,
		} ).format( amount );
	} catch {
		return `${ amount } ${ currency }`;
	}
}

/**
 * A number with the locale's group separators.
 *
 * @param {?number} value
 * @return {string} Number.
 */
export function formatNumber( value ) {
	return typeof value === 'number' ? value.toLocaleString() : '—';
}

/**
 * The secret key as the API shows it: its prefix and an ellipsis. Never the key.
 *
 * @param {?string} prefix `keys.secret_key_prefix`, e.g. `sk_live_9f2c`.
 * @return {string} Masked key.
 */
export function maskSecret( prefix ) {
	return prefix ? `${ prefix }…` : '';
}

/**
 * The message of a failed `apiFetch` call. The plugin's routes translate their messages,
 * so the app shows them as they are.
 *
 * @param {*}      error
 * @param {string} fallback Message for a network error without a body.
 * @return {string} Message.
 */
export function errorMessage( error, fallback ) {
	return typeof error?.message === 'string' && error.message !== ''
		? error.message
		: fallback;
}

/**
 * Field errors of a 422 from `PUT /llm` (`data.errors.field = [messages]`).
 *
 * @param {*} error
 * @return {Object<string, string>} One message per field.
 */
export function fieldErrors( error ) {
	const errors = error?.data?.errors;

	if ( ! errors || typeof errors !== 'object' ) {
		return {};
	}

	return Object.fromEntries(
		Object.entries( errors )
			.filter(
				( [ , messages ] ) =>
					Array.isArray( messages ) && messages.length
			)
			.map( ( [ field, messages ] ) => [
				field,
				String( messages[ 0 ] ),
			] )
	);
}

/**
 * Whether a URL is a full https URL. The REST routes already check the host; this keeps
 * the browser from following anything else if a proxy changes the answer.
 *
 * @param {*} url
 * @return {boolean} Safe to open.
 */
export function isHttpsUrl( url ) {
	try {
		return new URL( url ).protocol === 'https:';
	} catch {
		return false;
	}
}

/**
 * The value when it is a valid date after `now`, else null. A trial or an end date that
 * has passed is no longer news, so the app does not print it.
 *
 * @param {?string} iso ISO 8601.
 * @param {Date}    now
 * @return {?string} The same value, or null.
 */
export function futureDate( iso, now = new Date() ) {
	if ( ! iso ) {
		return null;
	}

	const time = new Date( iso ).getTime();

	return Number.isNaN( time ) || time <= now.getTime() ? null : iso;
}
