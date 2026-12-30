const { test, expect } = require( '@playwright/test' );
const {
	CARDS,
	cardInput,
	completeThreeDsChallengeIfShown,
	expectOrderReceived,
	fillCard,
	waitForCardFields,
} = require( '../utils/checkout' );
const { THREE_DS_SKIP_REASON, supportsThreeDs } = require( '../utils/env' );
const { isStoreSeeded } = require( '../utils/fixtures' );
const { routeLocalMoneiJs } = require( '../utils/monei-js-local' );
const {
	activatePluginUnderTest,
	wpCli,
	writeOptions,
} = require( '../utils/wp-cli' );
const {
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
} = require( '../utils/webmcp' );

/**
 * WebMCP checkout tools on the WooCommerce Blocks checkout: the conformance
 * scenarios of docs/checkout-tools-contract.md in MONEI/monei-js, by their
 * exact names, plus the test mode the summary must carry.
 *
 * Expected run on a seeded HTTPS store: 13 passed. In CI (wp-env, HTTP):
 * 12 passed, 1 skipped (scenario 6 pays with a card, and 3DS needs a public HTTPS
 * store). On a store that `pnpm test:e2e:seed` did not seed: 10 passed, 3 skipped
 * (scenarios 4, 5 and 6 need a real MONEI test key).
 *
 * Every test fails on a `console.warn` from monei.js: it means the adapter
 * returned a shape the contract refuses.
 */

const CARD_REDIRECT = { enabled: 'yes', mode: 'yes', tokenization: 'no' };
const BILLING_FIELDS = {
	'billing-first_name': BILLING.firstName,
	'billing-last_name': BILLING.lastName,
	'billing-address_1': BILLING.address,
	'billing-postcode': BILLING.postcode,
	'billing-city': BILLING.city,
	'billing-phone': BILLING.phone,
};
const CARD_SINGLE = { ...EMBEDDED_GATEWAYS.monei, card_field_layout: 'single' };
const CARDHOLDER_NAME = `${ BILLING.firstName } ${ BILLING.lastName }`;
const NOT_SEEDED_SKIP_REASON =
	'Opening the MONEI payment page or paying with a card needs a store with a real MONEI test key; set MONEI_TEST_API_KEY and run pnpm test:e2e:seed';

/**
 * Fill the Blocks billing form, except the fields the test leaves untouched.
 * @param {import('@playwright/test').Page} page      - Page under test
 * @param {Object}                          overrides - Field id to value; null leaves the field untouched
 */
const fillBilling = async ( page, overrides = {} ) => {
	await page.locator( '#email' ).fill( BILLING.email );
	await page.locator( '#billing-country' ).selectOption( BILLING.country );
	for ( const [ id, value ] of Object.entries( {
		...BILLING_FIELDS,
		...overrides,
	} ) ) {
		if ( value !== null ) {
			await page.locator( `#${ id }` ).fill( value );
		}
	}
	await page
		.locator( '#billing-state' )
		.selectOption( { label: BILLING.state } );
	// Blocks sends the address after a field loses focus.
	await page.locator( '#billing-phone' ).blur();
};

/**
 * Hold the next Store API batch that selects a shipping rate. WooCommerce 11
 * sends a rate change through `/wc/store/v1/batch`, also with plain
 * permalinks (`?rest_route=`).
 * @param {import('@playwright/test').Page} page - Page under test
 * @return {Promise<{isHeld: Promise<void>, release: Function}>} Controls
 */
const holdShippingRateRequest = async ( page ) => {
	let markHeld;
	let release;
	const isHeld = new Promise( ( resolve ) => ( markHeld = resolve ) );
	const released = new Promise( ( resolve ) => ( release = resolve ) );
	await page.route(
		( url ) =>
			decodeURIComponent( url.href ).includes( '/wc/store/v1/batch' ),
		async ( route ) => {
			if (
				( route.request().postData() || '' ).includes(
					'select-shipping-rate'
				)
			) {
				markHeld();
				await released;
			}
			await route.continue();
		}
	);
	return { isHeld, release };
};

let state;
let checkoutPath;
let warnings;
let hasCart;

/**
 * Open the Blocks checkout with one seeded product in the cart.
 * @param {import('@playwright/test').Page} page - Page under test
 */
const gotoCheckout = async ( page ) => {
	if ( ! hasCart ) {
		await page.goto( `/?add-to-cart=${ state.productId }` );
		hasCart = true;
	}
	await page.goto( checkoutPath );
};

/**
 * Open the Blocks checkout and wait for the MONEI checkout tools.
 * @param {import('@playwright/test').Page} page - Page under test
 */
const openCheckout = async ( page ) => {
	await gotoCheckout( page );
	await waitForCheckoutTools( page );
};

/**
 * Record the place order requests. A payment method change also posts to
 * /checkout, with `__experimental_calc_totals`, to update the draft order.
 * @param {import('@playwright/test').Page} page - Page under test
 * @return {string[]} Request URLs, filled while the page runs
 */
const watchOrderRequests = ( page ) => {
	const requests = [];
	page.on( 'request', ( request ) => {
		const url = decodeURIComponent( request.url() );
		if (
			request.method() === 'POST' &&
			/\/wc\/store\/v1\/checkout(?![\w/-])/.test( url ) &&
			! url.includes( '__experimental_calc_totals' )
		) {
			requests.push( url );
		}
	} );
	return requests;
};

/**
 * Answer the card token requests in the place of MONEI. The last call wins.
 * @param {import('@playwright/test').Page} page          - Page under test
 * @param {Object}                          answer        - The answer
 * @param {number}                          answer.status - HTTP status
 * @param {Object}                          answer.json   - Body
 */
const answerCardToken = ( page, { status, json } ) =>
	page.route( /\/v1\/tokens(\?|$)/, ( route ) =>
		route.fulfill( {
			status,
			json,
			headers: { 'access-control-allow-origin': '*' },
		} )
	);

const readSummary = ( page ) => callTool( page, 'monei_get_checkout_summary' );

const findMethod = ( summary, method ) =>
	summary.paymentMethods.find( ( entry ) => entry.method === method );

const setUpSuite = ( { key } ) => {
	test.beforeAll( () => {
		activatePluginUnderTest();
		state = seedStore( { key } );
		checkoutPath = wpCli( [
			'eval',
			'echo wp_make_link_relative( wc_get_checkout_url() );',
		] );
	} );

	test.afterAll( () => restoreStore( state ) );

	test.beforeEach( async ( { page } ) => {
		writeGatewaySettings( EMBEDDED_GATEWAYS );
		writeOptions( {
			monei_webmcp_enabled: null,
			monei_apikey_mode: 'test',
		} );
		hasCart = false;
		await routeLocalMoneiJs( page );
		warnings = collectMoneiWarnings( page );
	} );

	test.afterEach( () => {
		expect( warnings, 'console.warn from monei.js' ).toEqual( [] );
	} );
};

test.describe( 'WebMCP checkout tools on the Blocks checkout', () => {
	setUpSuite( { key: 'fake' } );

	// Bug: the summary differs from what the gateway charges, so an agent
	// confirms one amount and the buyer pays another.
	test( 'summary totals equal the MONEI amount', async ( { page } ) => {
		await test.step( '19.99, 21 % tax, one 5.00 shipping rate', async () => {
			const taxRateId = addTaxRate( '21.0000' );
			const zoneId = addShippingZone( [ '5.00' ] );
			writeOptions( { woocommerce_calc_taxes: 'yes' } );
			try {
				await openCheckout( page );
				const summary = await readSummary( page );
				// 19.99 + 4.20 tax + 5.00 shipping + 1.05 shipping tax.
				expect( summary ).toMatchObject( {
					currency: 'EUR',
					amountTotal: 3024,
					amountShipping: 605,
					amountTax: 525,
					lineItems: [
						{ name: PRODUCT_NAME, quantity: 1, amountTotal: 2419 },
					],
				} );
			} finally {
				writeOptions( { woocommerce_calc_taxes: 'no' } );
				removeShippingZone( zoneId );
				removeTaxRate( taxRateId );
			}
		} );

		await test.step( 'store decimals 0, a 19.99 product', async () => {
			writeOptions( { woocommerce_price_num_decimals: '0' } );
			try {
				await openCheckout( page );
				// monei_price_format of 20, not currency_minor_unit: 2000, not 20.
				expect( ( await readSummary( page ) ).amountTotal ).toBe(
					2000
				);
			} finally {
				writeOptions( { woocommerce_price_num_decimals: '2' } );
			}
		} );

		await test.step( 'store decimals 3, a 19.995 product', async () => {
			writeOptions( { woocommerce_price_num_decimals: '3' } );
			setProductPrice( state.productId, '19.995' );
			try {
				await openCheckout( page );
				// The PHP truncation, not Math.round: 1999, not 2000.
				expect( ( await readSummary( page ) ).amountTotal ).toBe(
					1999
				);
			} finally {
				setProductPrice( state.productId, '19.99' );
				writeOptions( { woocommerce_price_num_decimals: '2' } );
			}
		} );
	} );

	// Bug: an agent refuses to pay a sandbox order it cannot tell is a test
	// (ChatGPT, 2026-12-21), or takes a live order for a test.
	test( 'summary testMode follows the MONEI API key mode', async ( {
		page,
	} ) => {
		await openCheckout( page );
		expect( ( await readSummary( page ) ).testMode ).toBe( true );

		writeOptions( { monei_apikey_mode: 'live' } );
		await openCheckout( page );
		expect( ( await readSummary( page ) ).testMode ).toBe( false );
	} );

	// Bug: the agent selects another method than asked, the wallet gateway is
	// reported under a method the contract does not list, or PayPal's flow
	// ignores its mode.
	test( 'select_payment_method selects Bizum', async ( { page } ) => {
		await openCheckout( page );
		expect( findMethod( await readSummary( page ), 'paypal' ).flow ).toBe(
			'click'
		);

		expect(
			await callTool( page, 'monei_select_payment_method', {
				method: 'bizum',
			} )
		).toEqual( {
			selected: 'bizum',
			next: 'Call monei_get_checkout_summary again.',
		} );
		expect( ( await readSummary( page ) ).selectedPaymentMethod ).toBe(
			'bizum'
		);

		await callTool( page, 'monei_select_payment_method', {
			method: 'googlePay',
		} );
		const walletSummary = await readSummary( page );
		expect( walletSummary.selectedPaymentMethod ).toBe( 'applePay' );
		expect( findMethod( walletSummary, 'applePay' ) ).toMatchObject( {
			flow: 'click',
			userMustClick: true,
		} );

		writeGatewaySettings( {
			monei_paypal: { enabled: 'yes', mode: 'yes' },
		} );
		await openCheckout( page );
		expect( findMethod( await readSummary( page ), 'paypal' ).flow ).toBe(
			'redirect'
		);
	} );

	// Bug: an untouched empty field is not reported, so the agent submits an
	// incomplete order.
	test( 'place_order with an untouched empty required field returns not_ready', async ( {
		page,
	} ) => {
		writeGatewaySettings( { monei: CARD_REDIRECT } );
		await openCheckout( page );
		await fillBilling( page, { 'billing-city': null } );

		expect( await callTool( page, 'monei_place_order' ) ).toEqual( {
			status: 'not_ready',
			message: 'Fill the missing fields first.',
			missing: [ { field: 'billing-city', label: 'City' } ],
		} );
	} );

	// Bug: after the store shows a payment error the agent cannot submit again
	// (a flag or an error state left set), so the agent and the buyer are
	// stuck. A refusal after the order request answers `submitted`: the request
	// was sent. Here MONEI refuses the fake key.
	test( 'place_order reaches the store again after a payment error', async ( {
		page,
	} ) => {
		writeGatewaySettings( { monei: CARD_REDIRECT } );
		const orderRequests = watchOrderRequests( page );
		await openCheckout( page );
		await fillBilling( page );

		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			'submitted'
		);
		await expect(
			page.locator( '.wc-block-components-notice-banner.is-error' )
		).toBeVisible();
		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			'submitted'
		);
		await expect.poll( () => orderRequests.length ).toBe( 2 );
	} );

	// Bug: the card form refuses the submit but Blocks does not see the refusal,
	// so the agent gets `submitted` for an order that was never sent. Or the
	// error of a failed card request stays and blocks every later try.
	for ( const layout of [ 'split', 'single' ] ) {
		test( `place_order answers error when the ${ layout } card form refuses, and works again`, async ( {
			page,
		} ) => {
			writeGatewaySettings( {
				monei: {
					...EMBEDDED_GATEWAYS.monei,
					card_field_layout: layout,
				},
			} );
			const orderRequests = watchOrderRequests( page );
			await openCheckout( page );
			await fillBilling( page );
			// The apostrophe breaks the name rule of the plugin, but the buyer can pay.
			await page
				.getByTestId( 'cardholder-name-input' )
				.fill( "Ana O'Brien" );
			await waitForCardFields( page, layout );

			await test.step( 'empty card', async () => {
				expect( await callTool( page, 'monei_place_order' ) ).toEqual( {
					status: 'error',
					message: expect.stringContaining( 'Enter a card number' ),
				} );
				// The tool also reads the text under the fields.
				await expect(
					page.locator(
						'.wc-block-components-notice-banner.is-error'
					)
				).toContainText( 'Enter a card number' );
			} );

			await test.step( 'MONEI refuses the card request', async () => {
				await answerCardToken( page, {
					status: 400,
					json: { status: 'ERROR', message: 'Refused by the test' },
				} );
				await fillCard( page, layout, CARDS.visaFrictionless );
				expect( await callTool( page, 'monei_place_order' ) ).toEqual( {
					status: 'error',
					message: expect.stringContaining(
						'MONEI token could not be generated.'
					),
				} );
			} );
			expect( orderRequests ).toEqual( [] );

			await test.step( 'MONEI accepts the card request', async () => {
				await answerCardToken( page, {
					status: 200,
					json: { token: 'e2e-card-token' },
				} );
				expect(
					( await callTool( page, 'monei_place_order' ) ).status
				).toBe( 'submitted' );
				await expect.poll( () => orderRequests.length ).toBe( 1 );
				await expect(
					page.locator(
						'.wc-block-components-notice-banner.is-error'
					)
				).toBeVisible();
			} );

			// Bug: the store refuses the order, the buyer changes the card, and
			// the token of the first card pays.
			await test.step( 'a changed card gets a new token', async () => {
				await answerCardToken( page, {
					status: 200,
					json: { token: 'e2e-changed-card-token' },
				} );
				const cvc = cardInput( page, layout, 'cvc' );
				await cvc.click();
				await cvc.press( 'ControlOrMeta+a' );
				await cvc.pressSequentially( '124', { delay: 40 } );
				await expect( cvc ).toHaveValue( '124' );
				const order = page.waitForRequest( ( request ) =>
					( request.postData() || '' ).includes(
						'monei_payment_token'
					)
				);
				expect(
					( await callTool( page, 'monei_place_order' ) ).status
				).toBe( 'submitted' );
				expect( ( await order ).postData() ).toContain(
					'e2e-changed-card-token'
				);
			} );
		} );
	}

	// Bug: the opt-out leaks the tools, the origin-trial token, or `tools` in
	// the card frame. The setting-on load first shows that each one is there,
	// so the absence is not a page that never rendered.
	test( 'setting off: no checkout tools, no origin-trial meta, no tools in the card frame allow attribute', async ( {
		page,
	} ) => {
		const cardFrame = page.locator(
			'[id^="monei-card-number"] iframe[src*="inner-card-input"]'
		);
		const readCardFrameAllow = async () => {
			await expect( cardFrame ).toBeVisible( { timeout: 60000 } );
			return cardFrame.getAttribute( 'allow' );
		};
		const countOriginTrialMeta = () =>
			page.locator( 'meta[http-equiv="origin-trial"]' ).count();

		await openCheckout( page );
		expect( await readCardFrameAllow() ).toContain( 'tools' );
		expect( await countOriginTrialMeta() ).toBe( 1 );

		writeOptions( { monei_webmcp_enabled: 'no' } );
		await gotoCheckout( page );
		expect( await readCardFrameAllow() ).not.toContain( 'tools' );
		expect(
			( await listToolNames( page ) ).filter( ( name ) =>
				name.startsWith( 'monei_' )
			)
		).toEqual( [] );
		expect( await countOriginTrialMeta() ).toBe( 0 );
	} );

	// Bug: the summary answers with the old total while Blocks recalculates.
	test( 'summary during a shipping change waits for the new total', async ( {
		page,
	} ) => {
		const zoneId = addShippingZone( [ '5.00', '9.00' ] );
		try {
			await openCheckout( page );
			expect( ( await readSummary( page ) ).amountTotal ).toBe( 2499 );

			const hold = await holdShippingRateRequest( page );
			await page
				.locator( 'input[name="radio-control-0"]' )
				.nth( 1 )
				.check();
			await hold.isHeld;

			let isAnswered = false;
			const summary = readSummary( page ).then( ( answer ) => {
				isAnswered = true;
				return answer;
			} );
			await page.waitForTimeout( 1000 );
			expect( isAnswered ).toBe( false );

			hold.release();
			// 19.99 + 9.00.
			expect( ( await summary ).amountTotal ).toBe( 2899 );
		} finally {
			removeShippingZone( zoneId );
		}
	} );

	// Bug: the adapter clicks Place order for a method the buyer changed after
	// monei.js validated the summary.
	test( 'place_order refuses when the live method differs from the validated one', async ( {
		page,
	} ) => {
		writeGatewaySettings( { monei: CARD_REDIRECT } );
		await keepCheckoutAdapter( page );
		const orderRequests = watchOrderRequests( page );

		await openCheckout( page );
		await fillBilling( page );
		await page
			.locator( '#radio-control-wc-payment-method-options-bacs' )
			.check();
		const ordersBefore = countOrders();

		expect(
			// As monei.js does: a settled summary read, then placeOrder.
			await page.evaluate( async () => {
				await window.moneiTestAdapter.getCheckout();
				return window.moneiTestAdapter.placeOrder( { method: 'card' } );
			} )
		).toEqual( {
			status: 'error',
			message:
				'The payment method selected on the page changed. Read the summary again.',
		} );
		await page.waitForTimeout( 1000 );
		expect( orderRequests ).toEqual( [] );
		expect( countOrders() ).toBe( ordersBefore );
	} );
} );

test.describe( 'WebMCP checkout tools on the Blocks checkout, real MONEI key', () => {
	test.skip( ! isStoreSeeded(), NOT_SEEDED_SKIP_REASON );
	setUpSuite( { key: 'store' } );

	// Bug: a redirect method never reaches the MONEI payment page.
	test( 'place_order on a redirect method opens the MONEI payment page', async ( {
		page,
	} ) => {
		writeGatewaySettings( { monei: CARD_REDIRECT } );
		await openCheckout( page );
		await fillBilling( page );

		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			'submitted'
		);
		await page.waitForURL( /^https:\/\/secure\.monei\.com\//, {
			timeout: 60000,
		} );
	} );

	// Bug: a refused submit locks the agent out, or the retry never reaches the
	// store. The first answer is `error`: the server refuses the postcode when
	// Blocks saves the address, before any place order request (recorded
	// 2026-12-21, WooCommerce 11.0.1).
	test( 'place_order works again after a refused submit', async ( {
		page,
	} ) => {
		writeGatewaySettings( { monei: CARD_REDIRECT } );
		await openCheckout( page );
		await fillBilling( page, { 'billing-postcode': 'ABCDE' } );

		const refused = await callTool( page, 'monei_place_order' );
		expect( refused.status ).toBe( 'error' );
		expect( refused.message ).toContain( 'postcode' );

		await page.locator( '#billing-postcode' ).fill( BILLING.postcode );
		await page.locator( '#billing-postcode' ).blur();
		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			'submitted'
		);
		await page.waitForURL( /^https:\/\/secure\.monei\.com\//, {
			timeout: 60000,
		} );
	} );

	// Bug: the card an agent fills never becomes a paid order, or MONEI charges
	// another amount than the summary the agent confirmed.
	test( 'place_order after fill_card pays the test order', async ( {
		page,
	} ) => {
		test.skip( ! supportsThreeDs(), THREE_DS_SKIP_REASON );
		writeGatewaySettings( { monei: CARD_SINGLE } );
		await openCheckout( page );
		await fillBilling( page );
		expect(
			await callTool( page, 'monei_select_payment_method', {
				method: 'card',
			} )
		).toHaveProperty( 'selected', 'card' );
		await page
			.getByTestId( 'cardholder-name-input' )
			.fill( CARDHOLDER_NAME );
		await waitForCardFields( page, 'single' );
		await fillCardWithTool( page );

		expect( await readSummary( page ) ).toMatchObject( {
			currency: 'EUR',
			amountTotal: 1999,
			selectedPaymentMethod: 'card',
			missing: [],
		} );
		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			'submitted'
		);
		await completeThreeDsChallengeIfShown( page );

		const orderId = await expectOrderReceived( page );
		await expect
			.poll( () => readOrder( orderId ) )
			.toEqual( {
				isPaid: true,
				total: '19.99',
				moneiStatus: 'SUCCEEDED',
			} );
	} );
} );
