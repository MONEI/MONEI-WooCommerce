const { test, expect } = require( '@playwright/test' );
const { activatePluginUnderTest, wpCli } = require( '../utils/wp-cli' );
const { restoreStore, seedStore } = require( '../utils/webmcp' );

/**
 * The classic card form after a refused order. No payment and no 3DS: the
 * store uses a fake MONEI key, and the refusal is the event WooCommerce sends.
 */

let state;
let checkoutPath;

test.describe( 'Classic checkout, card token after a refused order', () => {
	test.beforeAll( () => {
		activatePluginUnderTest();
		state = seedStore( { checkout: 'classic' } );
		checkoutPath = wpCli( [
			'eval',
			'echo wp_make_link_relative( wc_get_checkout_url() );',
		] );
	} );

	test.afterAll( () => restoreStore( state ) );

	// Bug: the retry after a refused order resends the used token, so MONEI
	// refuses it again and the buyer cannot pay without a reload.
	test( 'a refused order removes the card token', async ( { page } ) => {
		await page.goto( `/?add-to-cart=${ state.productId }` );
		// The first refresh replaces the payment section, and any input in it.
		const isRefreshed = page.waitForResponse( ( response ) =>
			response.url().includes( 'wc-ajax=update_order_review' )
		);
		await page.goto( checkoutPath );
		await isRefreshed;
		await expect( page.locator( '.blockUI' ) ).toHaveCount( 0 );
		await expect( page.locator( '#payment-form' ) ).toBeAttached();
		const token = page.locator( '#monei_payment_token' );

		// As create_hidden_input adds it once MONEI returns the token.
		await page.evaluate( () => {
			const input = document.createElement( 'input' );
			input.type = 'hidden';
			input.id = 'monei_payment_token';
			input.name = 'monei_payment_token';
			input.value = 'used-token';
			document.getElementById( 'payment-form' ).appendChild( input );
		} );
		await expect( token ).toHaveCount( 1 );

		// As WooCommerce's submit_error does after the order request fails.
		await page.evaluate( () =>
			window
				.jQuery( document.body )
				.trigger( 'checkout_error', [
					'<div class="woocommerce-error">Refused</div>',
				] )
		);
		await expect( token ).toHaveCount( 0 );
	} );
} );
