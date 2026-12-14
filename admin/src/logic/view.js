/**
 * Which screen the app shows.
 */

/** The tabs of a connected store, in order. */
export const TABS = [ 'dashboard', 'sync', 'widget', 'subscription' ];

/** Old tab names in saved links, and the tab that took their place. */
const TAB_ALIASES = { analytics: 'dashboard' };

/**
 * The wizard while there is no key or the first-run flag is set; else the tabs.
 *
 * @param {{connected: boolean, onboarding: boolean}} state
 * @return {'wizard'|'tabs'} Screen.
 */
export function screenFor( state ) {
	return ! state.connected || state.onboarding ? 'wizard' : 'tabs';
}

/**
 * The wizard step to open: connect without a key; else the first sync.
 *
 * @param {{connected: boolean}} state
 * @return {'connect'|'sync'} Step.
 */
export function firstWizardStep( state ) {
	return state.connected ? 'sync' : 'connect';
}

/**
 * The tab to open, from `?tab=`; an old name opens the tab that replaced it, anything
 * unknown the Dashboard.
 *
 * @param {?string} tab
 * @return {string} Tab name.
 */
export function initialTab( tab ) {
	const name = TAB_ALIASES[ tab ] ?? tab;

	return TABS.includes( name ) ? name : TABS[ 0 ];
}
