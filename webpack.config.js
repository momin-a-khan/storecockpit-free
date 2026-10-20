/**
 * Build for the panel. React comes from WordPress itself (wp-element / react-jsx-runtime), so it is not bundled.
 *
 * - assets/bundle/app.js: the panel shell (src/app).
 * - assets/bundle/modules/{id}.js: one file per module with React screens (modules/{id}/src/index.js), loaded
 *   only when one of its screens is first opened.
 *
 * Module code imports shared pieces from '@storecockpit/app'; that maps to window.stcp (set by app.js), so
 * components, toasts and the API exist once.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const DependencyExtractionWebpackPlugin = require( '@wordpress/dependency-extraction-webpack-plugin' );

const entry = { app: './src/app/index.js' };

for ( const id of fs.readdirSync( path.resolve( __dirname, 'modules' ) ) ) {
	const file = `./modules/${ id }/src/index.js`;
	if ( fs.existsSync( path.resolve( __dirname, file ) ) ) {
		entry[ `modules/${ id }` ] = file;
	}
}

module.exports = {
	...defaultConfig,
	entry,
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'assets/bundle' ),
	},
	plugins: [
		...defaultConfig.plugins.filter( ( plugin ) => ! ( plugin instanceof DependencyExtractionWebpackPlugin ) ),
		new DependencyExtractionWebpackPlugin( {
			requestToExternal( request ) {
				return request === '@storecockpit/app' ? 'stcp' : undefined;
			},
			requestToHandle( request ) {
				return request === '@storecockpit/app' ? 'stcp-app' : undefined;
			},
		} ),
	],
};
