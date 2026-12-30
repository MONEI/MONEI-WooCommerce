const { expect } = require( '@playwright/test' );
const { CARDS, CARD_CVC, CARD_EXPIRY, SINGLE_MOUNT } = require( './checkout' );
const { readOptions, toPhpValue, wpCli, writeOptions } = require( './wp-cli' );

/**
 * Store fixture of the WebMCP checkout tools specs.
 *
 * Most scenarios need no MONEI key: a fake test key and its stored MONEI payment
 * methods make every gateway available without a call to MONEI. The others use
 * the key of the seed, and only scenario 6 pays. Each option the fixture writes
 * is saved first and put back after.
 */

/**
 * A fixed fake account id. seedStore knows the store of an interrupted run by it.
 */
const ACCOUNT_ID = '00000000-0000-4000-8000-0000000e2e01';

const TEST_KEY = 'pk_test_00000000000000000000000000000000';
const LIVE_KEY = 'pk_live_00000000000000000000000000000000';

const GATEWAY_IDS = [
	'monei',
	'monei_bizum',
	'monei_paypal',
	'monei_mbway',
	'monei_multibanco',
	'monei_apple_google',
];

const OPTIONS = [
	'woocommerce_currency',
	'woocommerce_default_country',
	'woocommerce_coming_soon',
	'woocommerce_calc_taxes',
	'woocommerce_prices_include_tax',
	'woocommerce_tax_display_cart',
	'woocommerce_price_num_decimals',
	'woocommerce_enable_guest_checkout',
	'woocommerce_bacs_settings',
	'woocommerce_gateway_order',
	'woocommerce_checkout_page_id',
	'monei_apikey_mode',
	'monei_test_apikey',
	'monei_test_accountid',
	'monei_live_apikey',
	'monei_live_accountid',
	'monei_webmcp_enabled',
	...GATEWAY_IDS.map( ( id ) => `woocommerce_${ id }_settings` ),
];

const PRODUCT_NAME = 'WebMCP e2e product';

/**
 * Billing address of the Blocks checkout. Madrid, so the base tax rate applies.
 */
const BILLING = {
	email: 'webmcp-e2e@example.com',
	firstName: 'Ada',
	lastName: 'Lovelace',
	address: 'Calle Mayor 1',
	postcode: '28013',
	city: 'Madrid',
	state: 'Madrid',
	country: 'ES',
	phone: '600000000',
};

/**
 * Write the gateway settings, each as its whole array.
 * @param {Object} settings - Gateway id to settings array
 */
const writeGatewaySettings = ( settings ) =>
	writeOptions(
		Object.fromEntries(
			Object.entries( settings ).map( ( [ id, value ] ) => [
				`woocommerce_${ id }_settings`,
				value,
			] )
		)
	);

/**
 * Every MONEI method enabled. Card and Bizum embedded, PayPal a button.
 */
const EMBEDDED_GATEWAYS = {
	monei: { enabled: 'yes', mode: 'no', tokenization: 'no' },
	monei_bizum: { enabled: 'yes', mode: 'no' },
	monei_paypal: { enabled: 'yes', mode: 'no' },
	monei_mbway: { enabled: 'yes' },
	monei_multibanco: { enabled: 'yes' },
	monei_apple_google: { enabled: 'yes', express_enabled: 'no' },
};

/**
 * Seed the store the specs read: EUR, Madrid, no tax, one 19.99 product and
 * every MONEI gateway, card first. Bank transfer is on as the non-MONEI method.
 *
 * Key `fake` (default): a fake MONEI key in test mode, live too, and their stored
 * payment methods, so the gateways show without a MONEI call and no payment
 * can start (MONEI refuses the key when an order is placed). Key
 * `store`: the key the store already has (the E2E seed puts the
 * `MONEI_TEST_API_KEY` account there), for scenarios that open the MONEI
 * payment page or pay with a card.
 *
 * Checkout `blocks` (default): the store's own checkout page. `classic`: a new
 * page with `[woocommerce_checkout]` becomes the store checkout; the gateways
 * load their classic scripts only on that page.
 * @param {{key: 'fake'|'store', checkout: 'blocks'|'classic'}} options - Which MONEI key and checkout
 * @return {{saved: Object, productId: string, classicPageId: ?string}} What restoreStore needs
 */
const seedStore = ( { key = 'fake', checkout = 'blocks' } = {} ) => {
	const saved = readOptions( OPTIONS );
	// A fake left by an interrupted run is not the store's own key.
	[ 'monei_test_accountid', 'monei_live_accountid' ].forEach( ( name ) => {
		if ( saved[ name ] === ACCOUNT_ID ) {
			throw new Error(
				`${ name } is the fake account of an interrupted WebMCP run. ` +
					'Restore the store key first.'
			);
		}
	} );

	let classicPageId = null;
	try {
		const productId = writeStore( { key } );
		if ( checkout === 'classic' ) {
			classicPageId = addClassicCheckoutPage();
		}
		return { saved, productId, classicPageId };
	} catch ( error ) {
		if ( classicPageId ) {
			wpCli( [ 'post', 'delete', classicPageId, '--force' ] );
		}
		// No half-seeded store with a fake key in it.
		writeOptions( saved );
		throw error;
	}
};

/**
 * Write the seeded store state.
 * @param {{key: 'fake'|'store'}} options - Which MONEI key the store uses
 * @return {string} Product id
 */
const writeStore = ( { key } ) => {
	writeOptions( {
		woocommerce_currency: 'EUR',
		woocommerce_default_country: 'ES:M',
		woocommerce_coming_soon: 'no',
		woocommerce_calc_taxes: 'no',
		woocommerce_prices_include_tax: 'no',
		woocommerce_tax_display_cart: 'excl',
		woocommerce_price_num_decimals: '2',
		woocommerce_enable_guest_checkout: 'yes',
		woocommerce_bacs_settings: { enabled: 'yes' },
		// The checkout preselects the first method. A fresh store lists bank
		// transfer first, so the card would not be selected.
		woocommerce_gateway_order: Object.fromEntries(
			[ ...GATEWAY_IDS, 'bacs' ].map( ( id, index ) => [ id, index ] )
		),
		monei_apikey_mode: 'test',
		monei_webmcp_enabled: null,
	} );
	writeGatewaySettings( EMBEDDED_GATEWAYS );
	if ( key === 'fake' ) {
		writeFakeKey();
	}

	return wpCli( [
		'eval',
		`$product = new WC_Product_Simple();
		$product->set_name( ${ toPhpValue( PRODUCT_NAME ) } );
		$product->set_regular_price( '19.99' );
		$product->set_status( 'publish' );
		echo $product->save();`,
	] );
};

/**
 * Add a page with `[woocommerce_checkout]` and make it the store checkout.
 * seedStore saved the previous checkout page id; restoreStore puts it back.
 * @return {string} Page id
 */
const addClassicCheckoutPage = () =>
	wpCli( [
		'eval',
		`$id = wp_insert_post( array(
			'post_title' => 'WebMCP classic checkout', 'post_status' => 'publish',
			'post_type' => 'page', 'post_content' => '[woocommerce_checkout]',
		) );
		update_option( 'woocommerce_checkout_page_id', $id );
		echo $id;`,
	] );

/**
 * A fake key in both modes, and the stored payment methods of each key. The next
 * call is due in a day, so the gateways never call MONEI.
 */
const writeFakeKey = () => {
	writeOptions( {
		monei_test_apikey: TEST_KEY,
		monei_test_accountid: ACCOUNT_ID,
		monei_live_apikey: LIVE_KEY,
		monei_live_accountid: ACCOUNT_ID,
	} );
	wpCli( [
		'eval',
		`$list = array(
			'paymentMethods' => array( 'card', 'bizum', 'paypal', 'mbway', 'multibanco', 'applePay', 'googlePay' ),
			'metadata'       => array(
				'mbway'      => array( 'countries' => array( 'ES' ) ),
				'multibanco' => array( 'countries' => array( 'ES' ) ),
			),
		);
		foreach ( ${ toPhpValue( [ TEST_KEY, LIVE_KEY ] ) } as $api_key ) {
			update_option( 'monei_payment_methods_' . hash( 'sha256', $api_key ), array(
				'list'       => $list,
				'list_at'    => time() + DAY_IN_SECONDS,
				'result'     => 'methods',
				'started_at' => time(),
				'answer_at'  => time(),
				'next_call'  => time() + DAY_IN_SECONDS,
			), false );
		}`,
	] );
};

/**
 * Put the store back as seedStore found it.
 * @param {{saved: Object, productId: string}} state - What seedStore returned
 */
const restoreStore = ( state ) => {
	if ( ! state ) {
		return;
	}
	try {
		// First: a WP-CLI call that still loads the fake key can store its payment
		// methods again.
		writeOptions( state.saved );
	} finally {
		wpCli( [
			'eval',
			`foreach ( ${ toPhpValue( [ TEST_KEY, LIVE_KEY ] ) } as $api_key ) {
				delete_option( 'monei_payment_methods_' . hash( 'sha256', $api_key ) );
			}
			wp_delete_post( ${ Number( state.productId ) }, true );
			if ( ${ Number( state.classicPageId ) } ) {
				wp_delete_post( ${ Number( state.classicPageId ) }, true );
			}`,
		] );
	}
};

/**
 * Set the regular price of the seeded product.
 * @param {string} productId - Product id
 * @param {string} price     - Price in major units, as WooCommerce stores it
 */
const setProductPrice = ( productId, price ) =>
	wpCli( [
		'eval',
		`$product = wc_get_product( ${ Number( productId ) } );
		$product->set_regular_price( ${ toPhpValue( price ) } );
		$product->save();`,
	] );

/**
 * Add a standard tax rate for every country. Shipping is taxed too.
 * @param {string} rate - Percent, e.g. '21.0000'
 * @return {string} Tax rate id, for removeTaxRate
 */
const addTaxRate = ( rate ) =>
	wpCli( [
		'eval',
		`echo WC_Tax::_insert_tax_rate( array(
			'tax_rate_country' => '', 'tax_rate_state' => '', 'tax_rate' => ${ toPhpValue(
				rate
			) },
			'tax_rate_name' => 'WebMCP e2e', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0,
			'tax_rate_shipping' => 1, 'tax_rate_order' => 0, 'tax_rate_class' => '',
		) );`,
	] );

/**
 * @param {string} id - Tax rate id from addTaxRate
 */
const removeTaxRate = ( id ) =>
	wpCli( [ 'eval', `WC_Tax::_delete_tax_rate( ${ Number( id ) } );` ] );

/**
 * Add a shipping zone for Spain with one flat rate per cost.
 * @param {string[]} costs - Flat rate costs in major units
 * @return {string} Zone id, for removeShippingZone
 */
const addShippingZone = ( costs ) =>
	wpCli( [
		'eval',
		`$zone = new WC_Shipping_Zone();
		$zone->set_zone_name( 'WebMCP e2e' );
		$zone->add_location( 'ES', 'country' );
		$zone->save();
		foreach ( ${ toPhpValue( costs ) } as $cost ) {
			$instance = $zone->add_shipping_method( 'flat_rate' );
			update_option( 'woocommerce_flat_rate_' . $instance . '_settings', array(
				'title' => 'Flat ' . $cost, 'tax_status' => 'taxable', 'cost' => $cost,
			) );
		}
		WC_Cache_Helper::get_transient_version( 'shipping', true );
		echo $zone->get_id();`,
	] );

/**
 * @param {string} id - Zone id from addShippingZone
 */
const removeShippingZone = ( id ) =>
	wpCli( [
		'eval',
		`WC_Shipping_Zones::delete_zone( ${ Number( id ) } );
		WC_Cache_Helper::get_transient_version( 'shipping', true );`,
	] );

/**
 * Count the store's orders, any status, drafts included.
 * @return {number} Order count
 */
const countOrders = () =>
	Number(
		wpCli( [
			'eval',
			"echo count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ) ) ) );",
		] )
	);

/**
 * Collect every `console.warn` from monei.js. Each conformance test must end
 * with none: a warning means the adapter returned a shape the contract refuses.
 * Every monei.js warning starts with `[MONEI]`. Browser warnings that name the
 * monei.js URL (a postMessage to a frame that is still loading) are not
 * monei.js calling `console.warn`.
 * @param {import('@playwright/test').Page} page - Page under test
 * @return {string[]} Warnings, filled while the page runs
 */
const collectMoneiWarnings = ( page ) => {
	const warnings = [];
	page.on( 'console', ( message ) => {
		if (
			message.type() === 'warning' &&
			message.text().startsWith( '[MONEI]' )
		) {
			warnings.push( message.text() );
		}
	} );
	return warnings;
};

/**
 * Names of the tools this document registered.
 * @param {import('@playwright/test').Page} page - Page under test
 * @return {Promise<string[]>} Tool names
 */
const listToolNames = ( page ) =>
	page.evaluate( async () => {
		const modelContext = document.modelContext;
		if ( ! modelContext ) {
			return [];
		}
		return ( await modelContext.getTools() ).map( ( tool ) => tool.name );
	} );

/**
 * Wait until the store checkout registered the MONEI checkout tools.
 * @param {import('@playwright/test').Page} page - Page under test
 */
const waitForCheckoutTools = ( page ) =>
	expect
		.poll( () => listToolNames( page ), { timeout: 30000 } )
		.toContain( 'monei_place_order' );

/**
 * Keep the plugin's adapter in `window.moneiTestAdapter`, so a test can call it
 * directly. Call it before the first navigation. The UMD build sets
 * `window.monei` to an empty object first and adds the exports to it after.
 * @param {import('@playwright/test').Page} page - Page under test
 */
const keepCheckoutAdapter = ( page ) =>
	page.addInitScript( () => {
		let monei;
		Object.defineProperty( window, 'monei', {
			configurable: true,
			get: () => monei,
			set: ( value ) => {
				monei = value;
				let register;
				const registerAndKeep = ( adapter ) => {
					window.moneiTestAdapter = adapter;
					return register( adapter );
				};
				Object.defineProperty( value, 'registerCheckoutTools', {
					configurable: true,
					enumerable: true,
					get: () => register && registerAndKeep,
					set: ( fn ) => ( register = fn ),
				} );
			},
		} );
	} );

/**
 * Call a tool as the browser does and parse its JSON answer. Chromium 159
 * takes the input as an object and returns the result as a JSON string.
 * @param {import('@playwright/test').Page} page  - Page under test
 * @param {string}                          name  - Tool name
 * @param {Object}                          input - Tool input
 * @return {Promise<Object>} The tool's answer
 */
const callTool = async ( page, name, input = {} ) =>
	JSON.parse(
		await page.evaluate(
			async ( { toolName, toolInput } ) => {
				const modelContext = document.modelContext;
				const tool = ( await modelContext.getTools() ).find(
					( entry ) => entry.name === toolName
				);
				if ( ! tool ) {
					throw new Error( `No tool ${ toolName }` );
				}
				const raw = await modelContext.executeTool( tool, toolInput );
				return JSON.parse( raw ).content[ 0 ].text;
			},
			{ toolName: name, toolInput: input }
		)
	);

/**
 * Fill the single card field as an agent does: with the `fill_card` tool that
 * the MONEI card frame registers. The card is the one that usually asks for no
 * 3DS challenge.
 * @param {import('@playwright/test').Page} page - Page under test
 */
const fillCardWithTool = async ( page ) => {
	const frameElement = await page
		.locator( `${ SINGLE_MOUNT } iframe` )
		.elementHandle();
	const cardFrame = await frameElement.contentFrame();
	await expect
		.poll( () => listToolNames( cardFrame ), { timeout: 30000 } )
		.toContain( 'fill_card' );
	expect(
		await callTool( cardFrame, 'fill_card', {
			number: CARDS.visaFrictionless,
			expiry: CARD_EXPIRY,
			cvc: CARD_CVC,
		} )
	).toMatchObject( { complete: true } );
};

/**
 * Read what the store recorded for an order.
 * @param {string} orderId - WooCommerce order id
 * @return {{isPaid: boolean, total: string, moneiStatus: string}} Order
 */
const readOrder = ( orderId ) =>
	JSON.parse(
		wpCli( [
			'eval',
			`$order = wc_get_order( ${ Number( orderId ) } );
			echo wp_json_encode( array(
				'isPaid'      => $order->is_paid(),
				'total'       => $order->get_total(),
				'moneiStatus' => $order->get_meta( '_payment_order_status_monei' ),
			) );`,
		] )
	);

module.exports = {
	BILLING,
	EMBEDDED_GATEWAYS,
	PRODUCT_NAME,
	addShippingZone,
	addTaxRate,
	callTool,
	collectMoneiWarnings,
	countOrders,
	fillCardWithTool,
	keepCheckoutAdapter,
	listToolNames,
	readOrder,
	removeShippingZone,
	removeTaxRate,
	restoreStore,
	seedStore,
	setProductPrice,
	waitForCheckoutTools,
	writeGatewaySettings,
};
