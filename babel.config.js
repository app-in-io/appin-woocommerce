/**
 * The WordPress Babel preset turns JSX into `react/jsx-runtime` calls. WordPress registers
 * that script (`react-jsx-runtime`) only from 6.6, and this plugin supports 6.3. The
 * classic runtime below turns JSX into `createElement` calls from `@wordpress/element`
 * instead, which every supported WordPress version ships. Config plugins run before the
 * preset's plugins, so no JSX is left for the preset's automatic runtime.
 *
 * @param {Object} api Babel config API.
 * @return {Object} Babel config.
 */
module.exports = ( api ) => {
	api.cache( true );

	return {
		presets: [ '@wordpress/babel-preset-default' ],
		plugins: [
			[
				'@babel/plugin-transform-react-jsx',
				{
					runtime: 'classic',
					pragma: 'createElement',
					pragmaFrag: 'Fragment',
				},
			],
		],
	};
};
