const fs = require( 'fs' );
const { test } = require( '@playwright/test' );

/**
 * Skip reason of every `webmcp` spec while monei.js with `registerCheckoutTools`
 * is not on js.monei.com.
 */
const MONEI_JS_LOCAL_SKIP_REASON =
	'monei.js with registerCheckoutTools is not released yet; set MONEI_JS_LOCAL';

/**
 * Serve the store's monei.js from the local build in `MONEI_JS_LOCAL`, or skip
 * the test when it is not set. Call it before the first navigation.
 *
 * Build it in monei-js with `vp run -F @monei-js/components build` (STAGE=dev
 * for an api.monei-dev.com key) and point the variable at
 * `packages/components/dist/monei.umd.production.min.js`.
 * @param {import('@playwright/test').Page} page - Page under test
 */
const routeLocalMoneiJs = async ( page ) => {
	const file = process.env.MONEI_JS_LOCAL;
	test.skip( ! file, MONEI_JS_LOCAL_SKIP_REASON );
	if ( ! fs.existsSync( file ) ) {
		throw new Error( `MONEI_JS_LOCAL names no file: ${ file }` );
	}
	await page.route( '**/v3/monei.js*', ( route ) =>
		route.fulfill( { path: file, contentType: 'application/javascript' } )
	);
};

module.exports = { MONEI_JS_LOCAL_SKIP_REASON, routeLocalMoneiJs };
