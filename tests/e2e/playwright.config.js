/**
 * E2E for the admin app, against the WordPress dev harness of the monorepo
 * (`make up-wp && make wp-setup`, http://woo.app-in.local). See README.md.
 */
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { defineConfig, devices } = require( '@playwright/test' );

const baseURL = process.env.WP_BASE_URL || 'http://woo.app-in.local';

/**
 * The IPv4 address of the WordPress host. OrbStack gives `*.local` an IPv6 and an IPv4
 * address; Chromium tries IPv6 first and sometimes cannot reach it. Pinning the IPv4
 * address makes every run reach the site.
 */
function ipv4( host ) {
	try {
		return execFileSync(
			process.execPath,
			[ '-e', `require('dns').lookup(${ JSON.stringify( host ) },{family:4},(e,a)=>process.stdout.write(a||''))` ],
			{ encoding: 'utf8' }
		).trim();
	} catch {
		return '';
	}
}

const host = new URL( baseURL ).hostname;
const address = host === 'localhost' ? '' : ipv4( host );

module.exports = defineConfig( {
	testDir: __dirname,
	testMatch: '*.spec.js',
	// One WordPress, one set of options: tests run one after another.
	workers: 1,
	fullyParallel: false,
	retries: 0,
	timeout: 30_000,
	reporter: [ [ 'list' ] ],
	outputDir: path.resolve( __dirname, '../../test-results' ),
	globalSetup: require.resolve( './global-setup.js' ),
	globalTeardown: require.resolve( './global-teardown.js' ),
	use: {
		baseURL,
		launchOptions: address ? { args: [ `--host-resolver-rules=MAP ${ host } ${ address }` ] } : {},
		storageState: path.join( __dirname, '.auth', 'admin.json' ),
		trace: 'retain-on-failure',
	},
	projects: [ { name: 'chromium', use: { ...devices[ 'Desktop Chrome' ] } } ],
} );
