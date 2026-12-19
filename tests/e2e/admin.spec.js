/**
 * The admin app on WooCommerce → AppIn Search.
 *
 * The dev harness sends plugin API calls to a remote sandbox, so every plugin route that
 * would call AppIn is answered in the browser (`mockRoute`). Routes that stay inside
 * WordPress (settings, onboarding, a refused key) run for real.
 */
const { test, expect } = require( '@playwright/test' );
const { connect, disconnect, option, wp } = require( './wp' );

const PAGE = '/wp-admin/admin.php?page=appinio-search';

/** Search analytics without any search: the Dashboard shows its empty state. */
const NO_SEARCHES = {
	days: 30,
	searches: 0,
	product_clicks: 0,
	alternative_clicks: 0,
	show_all_clicks: 0,
	click_through_rate: null,
	previous_searches: 0,
	previous_click_through_rate: null,
	searches_with_click: 0,
	previous_searches_with_click: 0,
	zero_result_searches: 0,
	missed_queries: [],
	no_click_queries: [],
	top_queries: [],
};

const STATUS = {
	running: false,
	operation: 'sync',
	published: 12,
	synced: 12,
	last_sync: '2026-12-09 10:00:00',
	delete_failed: 0,
	indexed: 12,
	pending: 0,
	index_status: 'completed',
	drift: false,
};

const ACCOUNT = {
	account: { email: 'o***@shop.test', domain: 'woo.app-in.local', connected_at: '2026-12-01T10:00:00Z' },
	keys: { public_key: 'pk_test_e2e', secret_key_prefix: 'sk_test_e2e' },
	plan: { code: 'free', label: 'Free', status: 'free', trial_ends_at: null, current_period_ends_at: null, price: null, currency: 'EUR', source: 'none' },
	usage: { requests: { used: 812, limit: 1000 }, tokens: { used: 1200, limit: 500000 }, resets_at: '2027-01-01T00:00:00Z' },
	byok: false,
	actions: { can_upgrade: true, can_manage: false, can_cancel: false },
	upgrade: { plan: 'pro', label: 'Pro', price: 29, currency: 'EUR' },
};

/**
 * A notice by its text. A notice also speaks its text into the screen-reader live region,
 * so the text is on the page twice.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} text
 */
const notice = ( page, text ) => page.locator( '.components-notice' ).getByText( text );

const LLM = {
	provider: 'appin',
	model: null,
	default_model: 'gpt-6-luna',
	default_models: { openai: 'gpt-6-luna', anthropic: 'claude-haiku-e2e' },
	key_set: false,
	key_last4: null,
	endpoint_set: false,
	api_version: null,
};

/**
 * Answer one plugin route in the browser.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} route  Path after `appinio/v1`, e.g. `/status`.
 * @param {Object} body
 * @param {number} status
 */
async function mockRoute( page, route, body, status = 200 ) {
	const pattern = new RegExp( `appinio(/|%2F)v1${ route.replace( /\//g, '(/|%2F)' ) }(\\?|&|$)` );

	await page.route( pattern, ( request ) =>
		request.fulfill( { status, contentType: 'application/json', body: JSON.stringify( body ) } )
	);
}

test.describe( 'not connected: the wizard', () => {
	test.beforeEach( () => disconnect() );

	test( 'asks for consent, then shows the reconnect-safe code step and goes to the tabs on a reconnect', async ( { page } ) => {
		await mockRoute( page, '/connect/request-otp', { status: 'sent', email: 'owner@shop.test', resend_in: 60 } );
		await mockRoute( page, '/connect/verify', { connected: true, created: false, onboarding: false } );
		await mockRoute( page, '/status', STATUS );
		await mockRoute( page, '/analytics', NO_SEARCHES );

		await page.goto( PAGE );
		await expect( page.getByRole( 'heading', { name: 'Connect your store' } ) ).toBeVisible();
		await expect( page.locator( '#appinio-admin-root' ).getByRole( 'tab' ) ).toHaveCount( 0 );

		await page.getByLabel( 'Email' ).fill( 'owner@shop.test' );
		const send = page.getByRole( 'button', { name: 'Send code' } );
		await expect( send ).toBeDisabled();
		await page.getByRole( 'checkbox' ).check();
		await expect( send ).toBeEnabled();
		await send.click();

		await expect( notice( page, 'only the address it was registered with gets a code' ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: /Resend code \(\d+ s\)/ } ) ).toBeDisabled();

		await page.getByLabel( 'Verification code' ).fill( '123456' );
		await page.getByRole( 'button', { name: 'Verify & connect' } ).click();

		// A reconnect (site.created = false) skips the first run.
		await expect( page.getByRole( 'tab', { name: 'Dashboard' } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Product sync' } ) ).toBeVisible();
	} );

	test( 'refuses a public key without calling AppIn', async ( { page } ) => {
		await page.goto( PAGE );
		await page.getByRole( 'button', { name: 'Enter the key' } ).click();
		await page.getByLabel( 'Secret key' ).fill( 'pk_live_abc' );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).click();

		await expect( notice( page, 'This is the public key.' ) ).toBeVisible();
		expect( option( 'appinio_api_key' ) ).toBe( '' );
	} );

	test( 'runs a new store through first sync and widget, then saves and finishes', async ( { page } ) => {
		// The verify answer of a new store; the real route also sets the first-run flag.
		await mockRoute( page, '/connect/request-otp', { status: 'sent', email: 'new@shop.test', resend_in: 60 } );
		await page.route( /appinio(\/|%2F)v1(\/|%2F)connect(\/|%2F)verify/, async ( request ) => {
			wp( 'option', 'update', 'appinio_api_key', 'sk_test_e2e' );
			wp( 'option', 'update', 'appinio_onboarding_pending', '1' );
			await request.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { connected: true, created: true, onboarding: true } ) } );
		} );
		await mockRoute( page, '/status', { ...STATUS, running: true, synced: 4 } );
		await mockRoute( page, '/sync', { ...STATUS, running: true, synced: 4 } );

		await page.goto( PAGE );
		await page.getByLabel( 'Email' ).fill( 'new@shop.test' );
		await page.getByRole( 'checkbox' ).check();
		await page.getByRole( 'button', { name: 'Send code' } ).click();
		await page.getByLabel( 'Verification code' ).fill( '123456' );
		await page.getByRole( 'button', { name: 'Verify & connect' } ).click();

		await expect( page.getByRole( 'heading', { name: 'First sync' } ) ).toBeVisible();
		await expect( page.getByText( '4 of 12 products sent' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Continue while it runs' } ).click();

		await expect( page.getByRole( 'heading', { name: 'Search widget' } ) ).toBeVisible();
		await expect( page.getByRole( 'radio', { name: 'Search field and AI search button' } ) ).toBeChecked();
		await expect( page.getByText( 'You have unsaved changes.' ) ).toBeHidden();
		await page.getByLabel( 'Widget theme' ).selectOption( 'dark' );
		await page.getByRole( 'button', { name: 'Finish' } ).click();

		await expect( page.getByRole( 'tab', { name: 'Widget' } ) ).toBeVisible();
		expect( option( 'appinio_widget_theme' ) ).toBe( 'dark' );
		expect( option( 'appinio_onboarding_pending' ) ).toBe( '' );
	} );
} );

test.describe( 'connected: the tabs', () => {
	test.beforeEach( async ( { page } ) => {
		connect();
		await mockRoute( page, '/status', STATUS );
		await mockRoute( page, '/analytics', NO_SEARCHES );
		await mockRoute( page, '/account', ACCOUNT );
		await mockRoute( page, '/llm', LLM );
	} );

	test( 'shows the four tabs and the subscription', async ( { page } ) => {
		await page.goto( PAGE );
		await expect( page.locator( '#appinio-admin-root' ).getByRole( 'tab' ) ).toHaveText( [ 'Dashboard', 'Sync settings', 'Widget', 'Plan & account' ] );
		await expect( notice( page, 'The AI search works. Shoppers can find all 12' ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Open your store' } ) ).toBeVisible();
		// The Dashboard: the analytics first, then the sync and the usage.
		await expect( page.getByText( 'In the AI search', { exact: true } ) ).toBeVisible();
		await expect( page.getByText( 'Published products', { exact: true } ) ).toBeVisible();
		await expect( page.getByText( 'Last full sync: 2026-12-09 10:00:00.' ) ).toBeVisible();
		await expect( page.getByText( /No searches in this period yet/ ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Sync settings' } ) ).toHaveAttribute( 'href', /tab=sync/ );
		await expect( page.getByRole( 'heading', { name: 'Usage this period' } ) ).toBeVisible();
		await expect( page.getByText( '812 of 1,000 (81%)' ) ).toBeVisible();
		await expect( page.getByRole( 'tabpanel' ).getByText( 'AI tokens' ) ).toHaveCount( 0 );

		await page.getByRole( 'tab', { name: 'Sync settings' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Sync settings' } ) ).toBeVisible();
		await expect( page.getByLabel( 'Sync products automatically' ) ).toBeVisible();

		await page.getByRole( 'tab', { name: 'Plan & account' } ).click();
		await expect( page ).toHaveURL( /tab=subscription/ );
		await expect( page.getByRole( 'heading', { name: 'Your plan' } ) ).toBeVisible();
		await expect( page.getByText( 'Free', { exact: true } ) ).toBeVisible();
		await expect( page.getByText( '812 of 1,000 (81%)' ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Upgrade to Pro' } ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'support@app-in.io' } ) ).toHaveAttribute( 'href', 'mailto:support@app-in.io' );

		// Keys and the AI provider sit behind folds under "Advanced".
		await expect( page.getByText( 'pk_test_e2e', { exact: true } ) ).toBeHidden();
		await page.getByText( 'Account & keys', { exact: true } ).click();
		await page.locator( 'summary', { hasText: 'AI provider' } ).click();
		await expect( page.getByText( 'pk_test_e2e', { exact: true } ) ).toBeVisible();
		await expect( page.getByText( 'sk_test_e2e…' ) ).toBeVisible();
		await expect( page.getByLabel( 'AI provider' ) ).toHaveValue( 'appin' );
		// Nothing changed yet: no save button.
		await expect( page.getByRole( 'button', { name: 'Save AI provider' } ) ).toHaveCount( 0 );

		await page.getByRole( 'button', { name: 'Disconnect store' } ).click();
		const dialog = page.getByRole( 'dialog', { name: 'Disconnect this store?' } );
		await expect( dialog ).toBeVisible();
		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
		await expect( dialog ).toHaveCount( 0 );
	} );

	test( 'shows the search analytics as text, per period', async ( { page } ) => {
		const periods = [];
		await page.route( /appinio(\/|%2F)v1(\/|%2F)analytics/, ( request ) => {
			periods.push( request.request().url() );
			// The 7-day period fails upstream: the 30-day numbers must not stay on screen.
			if ( /days(=|%3D)7/.test( request.request().url() ) ) {
				return request.fulfill( {
					status: 502,
					contentType: 'application/json',
					body: JSON.stringify( { code: 'appinio_upstream', message: 'AppIn did not answer.' } ),
				} );
			}
			return request.fulfill( {
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify( {
					days: 30,
					from: '2026-11-14T00:00:00Z',
					to: '2026-12-14T00:00:00Z',
					searches: 1240,
					product_clicks: 310,
					alternative_clicks: 12,
					show_all_clicks: 45,
					click_through_rate: 0.212,
					previous_searches: 980,
					previous_click_through_rate: 0.185,
					searches_with_click: 263,
					previous_searches_with_click: 210,
					zero_result_searches: 31,
					missed_queries: [ { query: 'unicorn boots', searches: 7 } ],
					no_click_queries: [],
					results_page_searches: 12,
					// `sources=all`: 1,240 searches in all, 1,228 of them in the window.
					window_searches: 1228,
					previous_window_searches: 975,
					top_queries: [
						{ query: '<img src=x onerror=alert(1)>', searches: 40, window_searches: 30, avg_results: 6, zero_results: false, product_clicks: 9, searches_with_click: 8, results_page_results: 24, standard_results: 3 },
						{ query: 'unicorn boots', searches: 7, window_searches: 7, avg_results: 0, zero_results: true, product_clicks: 0, searches_with_click: 0, results_page_results: null, standard_results: 0 },
						{ query: 'hoodie', searches: 5, window_searches: 5, avg_results: 6, zero_results: false, product_clicks: 1, searches_with_click: 1, results_page_results: null, standard_results: 2 },
					],
				} ),
			} );
		} );

		await page.goto( `${ PAGE }&tab=analytics` );
		// The good news first: the key figures and the top searches, then the neutral reports.
		await expect( page.locator( '.appinio-tile__label' ) ).toHaveText( [ 'Searches', 'Click-through rate', 'Searches with results' ] );
		await expect( page.locator( '#appinio-admin-root h3' ) ).toContainText( [ 'Top searches', 'Searches with no results' ] );
		await expect( page.getByRole( 'heading', { name: 'To improve' } ) ).toHaveCount( 0 );
		await expect( page.getByText( '1,240', { exact: true } ) ).toBeVisible();
		// A share is the big number, the count is the line under it.
		await expect( page.getByText( '21.2%', { exact: true } ) ).toBeVisible();
		// The rate is of the window: only the window records clicks.
		await expect( page.getByText( '263 of 1,228 searches in the AI search window led to a product click' ) ).toBeVisible();
		await expect( page.getByText( 'Previous 30 days: 18.5%' ) ).toBeVisible();
		// 1,240 against 980 searches: 27% more. The arrow is hidden from screen readers.
		await expect( page.locator( '.appinio-tile__trend--up' ).first() ).toHaveText( '▲ 27% more searches than in the previous 30 days' );
		await expect( page.locator( '.appinio-tile__trend--up [aria-hidden="true"]' ).first() ).toHaveText( '▲' );
		await expect( page.getByText( 'Nov 14, 2026 – Dec 14, 2026' ) ).toBeVisible();
		// 31 of 1,240 searches found nothing: 97.5% found products.
		await expect( page.getByText( '97.5%', { exact: true } ) ).toBeVisible();
		await expect( page.getByText( '1,209 of 1,240 searches', { exact: true } ) ).toBeVisible();
		// A query is visitor input: it shows as text, never as markup.
		await expect( page.getByRole( 'rowheader', { name: '<img src=x onerror=alert(1)>' } ) ).toBeVisible();
		await expect( page.locator( '#appinio-admin-root img[src="x"]' ) ).toHaveCount( 0 );
		// Searches and rate first, then the products found: by the AI search (the results-page count
		// when there is one, else the window count, "6+" at the window limit), then by WooCommerce.
		// 40 searches in all; 8 of the 30 in the window got a click: 26.7%.
		await expect( page.getByRole( 'row', { name: /<img src=x onerror=alert\(1\)>\s*40\s*26\.7%\s*24\s*3/ } ) ).toBeVisible();
		await expect( page.getByRole( 'row', { name: /hoodie\s*5\s*20%\s*(6\+|At least 6)\s*2/ } ) ).toBeVisible();
		await expect( page.locator( 'abbr[title="At least 6"]' ) ).toHaveText( '6+' );
		await expect( page.getByText( 'Counts searches in the AI search window and on your results page. Bots are not counted.', { exact: false } ) ).toBeVisible();
		await expect( page.getByText( 'Your results page also served', { exact: false } ) ).toHaveCount( 0 );
		await expect( page.getByRole( 'table', { name: 'Searches with no results' } ).getByRole( 'rowheader', { name: 'unicorn boots' } ) ).toBeVisible();
		await expect( page.getByText( 'The search found no matching products for these queries. Shoppers may have seen suggested products instead.' ) ).toBeVisible();
		// A report without rows is not shown.
		await expect( page.getByRole( 'heading', { name: 'Searches without a click' } ) ).toHaveCount( 0 );

		await page.getByLabel( 'Period' ).selectOption( '7' );
		await expect.poll( () => periods.some( ( url ) => /days(=|%3D)7/.test( url ) ) ).toBe( true );
		await expect( page.getByText( '263 of 1,228 searches in the AI search window led to a product click' ) ).toHaveCount( 0 );
	} );

	test( 'waits for a paid plan to activate after Stripe Checkout', async ( { page } ) => {
		// The first answers say the payment is being applied; then Pro is active.
		let reads = 0;
		await page.unroute( /appinio(\/|%2F)v1(\/|%2F)account/ );
		await page.route( /appinio(\/|%2F)v1(\/|%2F)account/, ( request ) => {
			reads++;
			const plan = reads < 3
				? { ...ACCOUNT.plan, status: 'activating' }
				: { ...ACCOUNT.plan, code: 'pro', label: 'Pro', status: 'active' };
			const actions = { can_upgrade: false, can_manage: reads >= 3, can_cancel: false };

			return request.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { ...ACCOUNT, plan, actions } ) } );
		} );

		await page.goto( `${ PAGE }&tab=subscription&appinio_return=checkout` );
		await expect( notice( page, 'Payment received. Your plan is being activated.' ) ).toBeVisible();
		await expect( page.getByText( 'Activating', { exact: true } ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Upgrade to Pro' } ) ).toHaveCount( 0 );
		await expect( page.getByText( 'managed by AppIn support' ) ).toHaveCount( 0 );

		await expect( notice( page, 'Payment done. Your Pro plan is active.' ) ).toBeVisible( { timeout: 20000 } );
		await expect( page.getByRole( 'button', { name: 'Manage payment and invoices' } ) ).toBeVisible();
	} );

	test( 'says nothing was charged after a cancelled checkout', async ( { page } ) => {
		await page.goto( `${ PAGE }&tab=subscription&appinio_return=cancelled` );
		await expect( notice( page, 'Checkout was cancelled. Nothing was charged.' ) ).toBeVisible();
	} );

	test( 'fills in the recommended model of a provider', async ( { page } ) => {
		await page.goto( `${ PAGE }&tab=subscription` );
		await page.locator( 'summary', { hasText: 'AI provider' } ).click();
		await page.getByLabel( 'AI provider' ).selectOption( 'anthropic' );

		await expect( page.getByLabel( 'Model' ) ).toHaveValue( 'claude-haiku-e2e' );
		await expect( page.getByText( 'AppIn recommends claude-haiku-e2e for this provider.' ) ).toBeVisible();
	} );

	test( 'old products in the search: auto-sync is off', async ( { page } ) => {
		await page.unroute( /appinio(\/|%2F)v1(\/|%2F)status/ );
		await mockRoute( page, '/status', { ...STATUS, indexed: 240, auto_sync: false, cleaned: false } );
		await mockRoute( page, '/sync', { ...STATUS, running: true, synced: 0 } );
		await page.goto( PAGE );

		await expect( notice( page, 'is off, so products that you unpublished or deleted stayed in the search' ) ).toBeVisible();
		const started = page.waitForRequest( ( r ) => /appinio(\/|%2F)v1(\/|%2F)sync/.test( r.url() ) && r.method() === 'POST' );
		await page.locator( '.appinio-status' ).getByRole( 'button', { name: 'Turn the setting on and sync all products' } ).click();
		await started;
		expect( option( 'appinio_auto_sync' ) ).toBe( '1' );
	} );

	test( 'old products in the search: no sync removed them yet', async ( { page } ) => {
		await page.unroute( /appinio(\/|%2F)v1(\/|%2F)status/ );
		await mockRoute( page, '/status', { ...STATUS, indexed: 240, auto_sync: true, cleaned: false } );
		await page.goto( PAGE );

		await expect( notice( page, 'Sync all products: the sync also removes them from the search.' ) ).toBeVisible();
		await expect( page.locator( '.appinio-status' ).getByRole( 'button', { name: 'Sync all products' } ) ).toBeVisible();
		await expect( page.locator( '.appinio-status' ).getByRole( 'link', { name: 'Write to support' } ) ).toHaveCount( 0 );
	} );

	test( 'old products in the search: only support can remove them', async ( { page } ) => {
		await page.unroute( /appinio(\/|%2F)v1(\/|%2F)status/ );
		await mockRoute( page, '/status', { ...STATUS, indexed: 240, auto_sync: true, cleaned: true } );
		await page.goto( PAGE );

		await expect( notice( page, 'The AI search has 240 products, but your store has 12 published products.' ) ).toBeVisible();
		await expect( notice( page, 'the plugin cannot find them any more. AppIn support can remove them.' ) ).toBeVisible();
		await expect( page.locator( '.appinio-status' ).getByRole( 'link', { name: 'Write to support' } ) ).toHaveAttribute( 'href', 'mailto:support@app-in.io' );
	} );

	test( 'saves the widget settings', async ( { page } ) => {
		await page.goto( `${ PAGE }&tab=widget` );
		await page.getByLabel( 'Widget theme' ).selectOption( 'auto' );
		await page.getByText( 'The AI search does not open?' ).click();
		await page.getByLabel( 'Custom CSS selector' ).check();
		await page.getByLabel( 'CSS selector', { exact: true } ).fill( '#site-search' );
		await page.getByLabel( 'Button label' ).fill( 'Find it' );
		await page.getByRole( 'radio', { name: 'Standard results' } ).first().check();
		await expect( page.locator( '.appinio-preview__button' ).first() ).toHaveText( /Find it/ );
		await expect( page.getByText( 'You have unsaved changes.' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( notice( page, 'Settings saved.' ) ).toBeVisible();
		await expect( page.getByText( 'You have unsaved changes.' ) ).toBeHidden();

		await page.reload();
		await expect( page.getByLabel( 'Widget theme' ) ).toHaveValue( 'auto' );
		await expect( page.getByLabel( 'CSS selector', { exact: true } ) ).toHaveValue( '#site-search' );
		await expect( page.getByLabel( 'Button label' ) ).toHaveValue( 'Find it' );
		await expect( page.getByRole( 'radio', { name: 'Standard results' } ).first() ).toBeChecked();
		expect( option( 'appinio_search_selector' ) ).toBe( '#site-search' );
	} );

	test( 'a colour field without a stored colour reads as the default', async ( { page } ) => {
		wp( 'eval', `update_option( 'appinio_widget_theme', 'dark' ); update_option( 'appinio_widget_accent_color', '#ff0000' );` );
		await page.goto( `${ PAGE }&tab=widget` );

		const field = ( legend ) => page.locator( '.appinio-color' ).filter( { hasText: legend } );

		await expect( field( 'Background colour' ) ).toContainText( 'No color selected' );
		await expect( field( 'Background colour' ) ).toContainText( 'No colour set. The default applies: #1E293B.' );
		await expect( field( 'Button colour' ) ).toContainText( 'No colour set. The default applies: #37B7FF.' );
		await expect( field( 'Accent colour' ) ).toContainText( 'Custom' );
		await expect( field( 'Accent colour' ) ).not.toContainText( 'No colour set' );

		await field( 'Accent colour' ).getByRole( 'button', { name: 'Clear' } ).click();
		await expect( field( 'Accent colour' ) ).toContainText( 'No color selected' );
		await expect( field( 'Accent colour' ) ).toContainText( 'No colour set. The default applies: #37B7FF.' );

		await page.getByLabel( 'Widget theme' ).selectOption( 'auto' );
		await expect( field( 'Background colour' ) ).toContainText( 'No colour set. The theme colour applies.' );

		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( notice( page, 'Settings saved.' ) ).toBeVisible();
		expect( option( 'appinio_widget_accent_color' ) ).toBe( '' );
	} );

	test( 'puts the decisions first and the look last', async ( { page } ) => {
		await page.goto( `${ PAGE }&tab=widget` );

		await expect( page.locator( '.appinio-widget__form .appinio-card__title' ) ).toHaveText( [
			'How visitors open the AI search',
			'Search results',
			'Add the AI search button',
			'Search window look',
			'AI search button look',
		] );
		await expect( page.getByRole( 'radio', { name: 'Search field and AI search button' } ) ).toBeChecked();
		await expect( page.locator( '.appinio-summary' ) ).toContainText( 'A click in the search field opens the AI search.' );

		await page.getByText( 'The AI search does not open?' ).click();
		await page.locator( '#appinio-open' ).getByRole( 'button', { name: 'How to add the button' } ).click();
		await expect( page.locator( '#appinio-button' ) ).toBeInViewport();
		await expect( page.locator( '#appinio-button' ) ).toContainText( 'Appearance → Editor' );
		await page.getByText( 'Button styles and shortcode options' ).click();
		await expect( page.locator( '#appinio-button' ) ).toContainText( 'variant="icon"' );
		await expect( page.locator( '.appinio-sample__style' ) ).toHaveText( [ /Icon and text/, /Icon only/ ] );
	} );

	test( 'keeps the standard search and offers AI search only through the button', async ( { page } ) => {
		await page.goto( `${ PAGE }&tab=widget` );
		await page.getByRole( 'radio', { name: 'Only the AI search button' } ).check();

		await expect( page.locator( '#appinio-open .components-notice' ) ).toContainText( 'Without it, visitors cannot open the AI search.' );
		await expect( page.getByText( 'The AI search does not open?' ) ).toBeHidden();
		await expect( page.locator( '.appinio-summary' ) ).toContainText( 'The search field keeps your standard search.' );

		const results = page.locator( '#appinio-admin-root' );
		await results.getByRole( 'radiogroup', { name: 'After a search from the search field (Enter)' } ).getByLabel( 'Standard results' ).check();
		await results.getByRole( 'radiogroup', { name: 'After "Show all results" in the AI search window' } ).getByLabel( 'Standard results' ).check();
		await expect( results.getByRole( 'checkbox', { name: 'Show AI results in the search lists of your theme' } ) ).toBeChecked();
		await results.getByRole( 'checkbox', { name: 'Show AI results in the search lists of your theme' } ).uncheck();
		await expect( page.locator( '.appinio-summary' ) ).toContainText( '"Show all results" in the AI search window shows the standard results of your store.' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( notice( page, 'Settings saved.' ) ).toBeVisible();

		expect( option( 'appinio_field_opens' ) ).toBe( '0' );
		expect( option( 'appinio_results_page' ) ).toBe( '0' );
		expect( option( 'appinio_show_all' ) ).toBe( 'standard' );
		expect( option( 'appinio_theme_lists' ) ).toBe( '0' );
	} );

	test( 'copies the button shortcode', async ( { page } ) => {
		// The harness is plain http, where browsers have no Clipboard API: stand one in.
		await page.addInitScript( () => {
			Object.defineProperty( window.navigator, 'clipboard', {
				value: { writeText: async ( text ) => ( window.copiedText = text ) },
			} );
		} );
		await page.goto( `${ PAGE }&tab=widget` );
		await page.getByRole( 'button', { name: 'Copy', exact: true } ).click();

		await expect( page.getByRole( 'button', { name: 'Copied' } ) ).toBeVisible();
		expect( await page.evaluate( () => window.copiedText ) ).toBe( '[appinio_search_button]' );
	} );

	test( 'selects the shortcode when the browser cannot copy', async ( { page } ) => {
		await page.goto( `${ PAGE }&tab=widget` );
		await page.getByRole( 'button', { name: 'Copy', exact: true } ).click();

		expect( await page.evaluate( () => window.getSelection().toString() ) ).toBe( '[appinio_search_button]' );
	} );
} );
