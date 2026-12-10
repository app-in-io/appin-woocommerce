/**
 * ESLint for the admin app: the wp-scripts default plus the classic JSX runtime of
 * babel.config.js. JSX compiles to `createElement` / `Fragment`, so a file imports them
 * from `@wordpress/element`, and these rules count that import as used.
 */
const defaults = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...defaults,
	{
		settings: { react: { pragma: 'createElement', fragment: 'Fragment' } },
		rules: { 'react/jsx-uses-react': 'error' },
	},
];
