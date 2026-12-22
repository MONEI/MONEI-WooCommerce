const fs = require( 'fs' );

/**
 * Serve the store's monei.js from the local build in `MONEI_JS_LOCAL`, for a
 * monei.js change that is not released yet. Unset: the store loads the released
 * monei.js from js.monei.com. Call it before the first navigation.
 *
 * Build it in monei-js with `vp run -F @monei-js/components build` (STAGE=dev
 * for an api.monei-dev.com key) and point the variable at
 * `packages/components/dist/monei.umd.production.min.js`.
 * @param {import('@playwright/test').Page} page - Page under test
 */
const routeLocalMoneiJs = async ( page ) => {
	const file = ( process.env.MONEI_JS_LOCAL || '' ).trim();
	if ( ! file ) {
		return;
	}
	if ( ! fs.existsSync( file ) ) {
		throw new Error( `MONEI_JS_LOCAL names no file: ${ file }` );
	}
	await page.route( '**/v3/monei.js*', ( route ) =>
		route.fulfill( { path: file, contentType: 'application/javascript' } )
	);
};

module.exports = { routeLocalMoneiJs };
