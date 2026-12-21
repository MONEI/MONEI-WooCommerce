/**
 * MONEI checkout tools for browser agents (WebMCP), on the store checkout.
 *
 * Contract: docs/checkout-tools-contract.md in MONEI/monei-js. A monei.js
 * build without `registerCheckoutTools` gets nothing from this file.
 * `window.moneiCheckoutTools` is printed by the plugin before this file.
 */
import { createBlocksCheckoutAdapter } from './helpers/monei-checkout-tools-blocks';
import { createClassicCheckoutAdapter } from './helpers/monei-checkout-tools-classic';

const registerAdapter = () => {
	const settings = window.moneiCheckoutTools;
	if (
		! settings ||
		typeof window.monei?.registerCheckoutTools !== 'function'
	) {
		return;
	}
	// Decided by the checkout block, not by the stores: a mini-cart block
	// registers the same stores on a classic checkout.
	const adapter = document.querySelector( '.wp-block-woocommerce-checkout' )
		? createBlocksCheckoutAdapter( settings )
		: createClassicCheckoutAdapter( settings );
	if ( adapter ) {
		window.monei.registerCheckoutTools( adapter );
	}
};

// After the footer scripts, so the Blocks data stores exist.
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', registerAdapter );
} else {
	registerAdapter();
}
