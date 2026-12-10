/**
 * What the "Show all results" link of the AI search window opens (WidgetSettings::SHOW_ALL).
 */
export const SHOW_ALL_AI = 'ai';
export const SHOW_ALL_STANDARD = 'standard';

/**
 * The current setup of the search on the store, as a list of facts for the Widget tab.
 * Each fact is a key; the tab turns it into a sentence.
 *
 * - `field_opens_ai` / `field_standard`: a click in the search field opens the AI search,
 *   or the field keeps the store's standard search.
 * - `button`: the AI search button opens the AI search where the owner adds it.
 * - `form_results_ai` / `form_results_standard`: the results page after a search in the
 *   store's search form.
 * - `show_all_ai` / `show_all_standard`: the page that "Show all results" opens.
 *
 * @param {Object} values Settings from `GET /settings`.
 * @return {string[]} Fact keys, in the order the tab shows them.
 */
export function setupSummary( values ) {
	const fieldOpens = values.appinio_field_opens !== false;

	return [
		fieldOpens ? 'field_opens_ai' : 'field_standard',
		'button',
		values.appinio_results_page === false
			? 'form_results_standard'
			: 'form_results_ai',
		values.appinio_show_all === SHOW_ALL_STANDARD
			? 'show_all_standard'
			: 'show_all_ai',
	];
}

/**
 * Whether visitors depend on the AI search button to open the AI search: the search field
 * does not open it.
 *
 * @param {Object} values Settings from `GET /settings`.
 * @return {boolean} True when only the button opens the AI search.
 */
export function needsButton( values ) {
	return values.appinio_field_opens === false;
}

/**
 * The settings the Widget tab sends on save: every value except the icon URL (only for the
 * preview), and no selector while the plugin finds the search field by itself.
 *
 * @param {Object} values       The values on the tab.
 * @param {string} selectorMode 'auto' or 'custom'.
 * @return {Object} The patch for `POST /settings`.
 */
export function savePatch( values, selectorMode ) {
	const patch = { ...values };

	delete patch.icon_url;

	if ( selectorMode === 'auto' ) {
		patch.appinio_search_selector = '';
	}

	return patch;
}

/**
 * Whether a save would change a saved setting.
 *
 * @param {Object} patch The patch from `savePatch()`.
 * @param {Object} saved Settings from `GET /settings`.
 * @return {boolean} True when at least one value differs.
 */
export function hasChanges( patch, saved ) {
	return Object.keys( patch ).some(
		( key ) => ( patch[ key ] ?? '' ) !== ( saved[ key ] ?? '' )
	);
}
