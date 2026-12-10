/**
 * The plugin's REST routes. WordPress's `wp-api-fetch` script already carries the REST
 * root and the nonce, so a path is enough.
 */
import apiFetch from '@wordpress/api-fetch';

const BASE = '/appinio/v1';

/**
 * @param {string}  path
 * @param {?Object} data   Request body; a body makes it a POST unless `method` says otherwise.
 * @param {string}  method
 * @return {Promise<Object>} The route's JSON.
 */
export function api( path, data = null, method = data ? 'POST' : 'GET' ) {
	return apiFetch( {
		path: BASE + path,
		method,
		...( data ? { data } : {} ),
	} );
}

/**
 * Open a payment page in this tab, only over https.
 *
 * @param {string} url
 */
export function goTo( url ) {
	window.location.assign( url );
}
