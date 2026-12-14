/**
 * WP-CLI in the dev harness (compose.wordpress.yml in the monorepo root).
 */
const { execFileSync } = require( 'node:child_process' );
const path = require( 'node:path' );

const COMPOSE =
	process.env.APPINIO_WP_COMPOSE ||
	path.resolve( __dirname, '../../../../../compose.wordpress.yml' );

/**
 * Run `wp <args>` in the wp-cli container and return its output.
 *
 * @param {string[]} args WP-CLI arguments.
 * @return {string} Output.
 */
function wp( ...args ) {
	return execFileSync(
		'docker',
		[ 'compose', '-f', COMPOSE, 'run', '--rm', '-q', 'wp-cli', 'wp', '--allow-root', ...args ],
		{ encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] }
	).trim();
}

/** Every option the admin app reads or writes. */
const OPTIONS = `[ 'appinio_api_key', 'appinio_public_key', 'appinio_onboarding_pending', 'appinio_search_selector',
	'appinio_widget_theme', 'appinio_widget_accent_color',
	'appinio_widget_background_color', 'appinio_widget_text_color', 'appinio_results_page', 'appinio_button_label', 'appinio_button_color',
	'appinio_button_text_color', 'appinio_button_icon', 'appinio_auto_sync', 'appinio_last_cleanup',
	'appinio_field_opens', 'appinio_show_all', 'appinio_theme_lists' ]`;

/** Every option and transient the admin app reads or writes. */
const RESET = `
foreach ( ${ OPTIONS } as $o ) { delete_option( $o ); }
delete_transient( 'appinio_account' );
delete_transient( 'appinio_remote_counts' );
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient\\\\_appinio\\\\_registration\\\\_pending\\\\_%'" );
`;

/** The store has no key: the wizard shows. */
function disconnect() {
	wp( 'eval', RESET );
}

/**
 * The store has keys (fake ones: every route that would send them to Appinio is mocked
 * in the browser) and the first run is finished.
 */
function connect() {
	wp( 'eval', RESET + `update_option( 'appinio_api_key', 'sk_test_e2e' ); update_option( 'appinio_public_key', 'pk_test_e2e' );` );
}

/**
 * An option value as text; '' when it does not exist.
 *
 * @param {string} name
 * @return {string} Value.
 */
function option( name ) {
	return wp( 'eval', `echo (string) get_option( ${ JSON.stringify( name ) }, '' );` );
}

/** The option that holds the store's own values while the tests run. Never a file. */
const BACKUP = 'appinio_e2e_backup';

/**
 * Keep the store's real options (a connected dev store has real keys) inside WordPress,
 * so the tests can replace them. A backup left by a run that crashed is kept, not
 * overwritten: it holds the real values.
 */
function backup() {
	wp(
		'eval',
		`if ( false === get_option( '${ BACKUP }' ) ) {
			$saved = [];
			foreach ( ${ OPTIONS } as $o ) { $v = get_option( $o, null ); if ( null !== $v ) { $saved[ $o ] = $v; } }
			add_option( '${ BACKUP }', $saved, '', false );
		}`
	);
}

/** Put the store's real options back and drop the backup. */
function restore() {
	wp(
		'eval',
		RESET +
			`$saved = get_option( '${ BACKUP }' );
			if ( is_array( $saved ) ) { foreach ( $saved as $o => $v ) { update_option( $o, $v ); } }
			delete_option( '${ BACKUP }' );`
	);
}

module.exports = { wp, option, connect, disconnect, backup, restore };
