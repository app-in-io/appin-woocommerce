/**
 * Put the store's own options back after the run (see backup() in wp.js).
 */
const { restore } = require( './wp' );

module.exports = async () => {
	restore();
};
