/**
 * MONEI checkout tools for browser agents (WebMCP), on the store checkout.
 *
 * Contract: docs/checkout-tools-contract.md in MONEI/monei-js. A monei.js
 * build without `registerCheckoutTools` gets nothing from this file.
 */
( () => {
	if ( typeof window.monei?.registerCheckoutTools !== 'function' ) {
		return;
	}
	// No platform adapter yet: nothing registers.
} )();
