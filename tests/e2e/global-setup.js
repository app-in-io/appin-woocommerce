/**
 * Sign the admin in without a password: WP-CLI mints the auth cookies of user `admin` in
 * the dev harness, and Playwright starts every test with them.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { wp, backup } = require( './wp' );

const STATE = path.join( __dirname, '.auth', 'admin.json' );

module.exports = async ( config ) => {
	backup();

	const baseURL = new URL( config.projects[ 0 ].use.baseURL );
	const user = process.env.APPINIO_E2E_USER || 'admin';
	const raw = wp(
		'eval',
		`$u = get_user_by( 'login', ${ JSON.stringify( user ) } );
		$exp = time() + DAY_IN_SECONDS;
		echo wp_json_encode( [
			'auth' => [ AUTH_COOKIE, wp_generate_auth_cookie( $u->ID, $exp, 'auth' ), ADMIN_COOKIE_PATH ],
			'plugins' => [ AUTH_COOKIE, wp_generate_auth_cookie( $u->ID, $exp, 'auth' ), PLUGINS_COOKIE_PATH ],
			'logged_in' => [ LOGGED_IN_COOKIE, wp_generate_auth_cookie( $u->ID, $exp, 'logged_in' ), COOKIEPATH ],
			'expires' => $exp,
		] );`
	);
	const minted = JSON.parse( raw.split( '\n' ).pop() );
	const cookie = ( [ name, value, cookiePath ] ) => ( {
		name,
		value,
		domain: baseURL.hostname,
		path: cookiePath,
		expires: minted.expires,
		httpOnly: true,
		secure: baseURL.protocol === 'https:',
		sameSite: 'Lax',
	} );

	fs.mkdirSync( path.dirname( STATE ), { recursive: true } );
	fs.writeFileSync(
		STATE,
		JSON.stringify( {
			cookies: [ cookie( minted.auth ), cookie( minted.plugins ), cookie( minted.logged_in ) ],
			origins: [],
		} )
	);
};
