/**
 * What PHP prints before the bundle (`SettingsPage::bootData()`).
 *
 * @return {Object} Boot data.
 */
export function bootData() {
	return window.appinioAdmin ?? {};
}

/** The public site that holds the legal pages. */
export const SITE_URL = 'https://app-in.io';

/** Support address shown wherever the merchant cannot fix a thing alone. */
export const SUPPORT_EMAIL = 'support@app-in.io';
