const { test, expect } = require( '@playwright/test' );
const {
	completeThreeDsChallengeIfShown,
	expectOrderReceived,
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
 * WebMCP checkout tools on the WooCommerce classic (shortcode) checkout: the
 * conformance scenarios of docs/checkout-tools-contract.md in MONEI/monei-js,
 * by their exact names, plus the test mode the summary must carry.
 *
 * Expected run on a seeded HTTPS store: 14 passed. In CI (wp-env, HTTP):
 * 13 passed, 1 skipped (scenario 6 pays with a card, and 3DS needs a public HTTPS
 * store). On a store that `pnpm test:e2e:seed` did not seed: 11 passed, 3 skipped
 * (scenario 6, and scenarios 4 and 5 with the MONEI payment page, need a real
 * MONEI test key).
 *
 * Every test fails on a `console.warn` from monei.js: it means the adapter
 * returned a shape the contract refuses.
 */

const CARD_REDIRECT = { enabled: 'yes', mode: 'yes', tokenization: 'no' };
const BILLING_FIELDS = {
	billing_first_name: BILLING.firstName,
	billing_last_name: BILLING.lastName,
	billing_address_1: BILLING.address,
	billing_postcode: BILLING.postcode,
	billing_city: BILLING.city,
	billing_phone: BILLING.phone,
	billing_email: BILLING.email,
};
const CARD_SINGLE = { ...EMBEDDED_GATEWAYS.monei, card_field_layout: 'single' };
const CARDHOLDER_NAME = `${ BILLING.firstName } ${ BILLING.lastName }`;
const NOT_SEEDED_SKIP_REASON =
	'Opening the MONEI payment page or paying with a card needs a store with a real MONEI test key; set MONEI_TEST_API_KEY and run pnpm test:e2e:seed';
/**
 * The first answer to a server refusal. WooCommerce marks the form
 * `processing` before it sends the order request, so the adapter answers
 * `submitted`, and the agent reads the store error on the page (recorded
 * 2026-12-21, WooCommerce 11.0.1).
 */
const SERVER_REFUSAL_STATUS = 'submitted';

/**
 * Fill the classic billing form, except the fields the test leaves untouched.
 * Country and state are Select2 widgets: WooCommerce listens to jQuery.
 * @param {import('@playwright/test').Page} page      - Page under test
 * @param {Object}                          overrides - Field id to value; null leaves the field untouched
 */
const fillBilling = async ( page, overrides = {} ) => {
	await page.evaluate( () =>
		window
			.jQuery( '#billing_country' )
			.val( 'ES' )
			.trigger( 'change' )
			.closest( 'form' )
			.find( '#billing_state' )
			.val( 'M' )
			.trigger( 'change' )
	);
	for ( const [ id, value ] of Object.entries( {
		...BILLING_FIELDS,
		...overrides,
	} ) ) {
		if ( value !== null ) {
			await page.locator( `#${ id }` ).fill( value );
		}
	}
};

/**
 * Select a payment method as a buyer does. Storefront hides the radio, so only
 * its label takes the click.
 * @param {import('@playwright/test').Page} page - Page under test
 * @param {string}                          id   - WooCommerce gateway id
 */
const selectGateway = async ( page, id ) => {
	await page.locator( `label[for="payment_method_${ id }"]` ).click();
	await expect( page.locator( `#payment_method_${ id }` ) ).toBeChecked();
};

/**
 * Hold the next classic recalculation request.
 * @param {import('@playwright/test').Page} page - Page under test
 * @return {Promise<{isHeld: Promise<void>, release: Function}>} Controls
 */
const holdOrderReviewRequest = async ( page ) => {
	let markHeld;
	let release;
	const isHeld = new Promise( ( resolve ) => ( markHeld = resolve ) );
	const released = new Promise( ( resolve ) => ( release = resolve ) );
	await page.route( '**/*wc-ajax=update_order_review*', async ( route ) => {
		markHeld();
		await released;
		await route.continue();
	} );
	return { isHeld, release };
};

/**
 * Wait until the classic checkout finished its current recalculation.
 * @param {import('@playwright/test').Page} page - Page under test
 */
const waitForIdleCheckout = async ( page ) => {
	await expect(
		page.locator( '.woocommerce-checkout-review-order-table .blockUI' )
	).toHaveCount( 0 );
	await expect( page.locator( 'form.checkout.processing' ) ).toHaveCount( 0 );
};

let state;
let checkoutPath;
let warnings;
let hasCart;

/**
 * Open the classic checkout with one seeded product in the cart.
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
 * Open the classic checkout and wait for the MONEI checkout tools.
 * @param {import('@playwright/test').Page} page - Page under test
 */
const openCheckout = async ( page ) => {
	await gotoCheckout( page );
	await waitForCheckoutTools( page );
	await waitForIdleCheckout( page );
};

/**
 * Record the place order requests.
 * @param {import('@playwright/test').Page} page - Page under test
 * @return {URLSearchParams[]} Posted form of each request, filled while the page runs
 */
const watchOrderRequests = ( page ) => {
	const requests = [];
	page.on( 'request', ( request ) => {
		if (
			request.method() === 'POST' &&
			/[?&]wc-ajax=checkout(?!\w)/.test( request.url() )
		) {
			requests.push( new URLSearchParams( request.postData() ) );
		}
	} );
	return requests;
};

const readSummary = ( page ) => callTool( page, 'monei_get_checkout_summary' );

const findMethod = ( summary, method ) =>
	summary.paymentMethods.find( ( entry ) => entry.method === method );

const setUpSuite = ( { key } ) => {
	test.beforeAll( () => {
		activatePluginUnderTest();
		state = seedStore( { key, checkout: 'classic' } );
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

test.describe( 'WebMCP checkout tools on the classic checkout', () => {
	setUpSuite( { key: 'fake' } );

	// Bug: the summary differs from what the gateway charges, so an agent
	// confirms one amount and the buyer pays another. The amounts are the
	// literals of the Blocks spec for the same cart: both checkouts agree.
	test( 'summary totals equal the MONEI amount', async ( { page } ) => {
		await test.step( '19.99, 21 % tax, one 5.00 shipping rate', async () => {
			const taxRateId = addTaxRate( '21.0000' );
			const zoneId = addShippingZone( [ '5.00' ] );
			writeOptions( { woocommerce_calc_taxes: 'yes' } );
			try {
				await openCheckout( page );
				// 19.99 + 4.20 tax + 5.00 shipping + 1.05 shipping tax.
				expect( await readSummary( page ) ).toMatchObject( {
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
		await selectGateway( page, 'monei' );
		await fillBilling( page, { billing_city: null } );
		await waitForIdleCheckout( page );

		expect( await callTool( page, 'monei_place_order' ) ).toEqual( {
			status: 'not_ready',
			message: 'Fill the missing fields first.',
			missing: [ { field: 'billing_city', label: 'Town / City' } ],
		} );
	} );

	// Bug: the empty MONEI cardholder name of the embedded card is not
	// reported, so the agent submits and the card step refuses it.
	test( 'summary missing lists the empty cardholder name of the embedded card', async ( {
		page,
	} ) => {
		await openCheckout( page );
		await selectGateway( page, 'monei' );
		await fillBilling( page );
		await waitForIdleCheckout( page );

		// The payment box slides open.
		await expect
			.poll( async () => ( await readSummary( page ) ).missing )
			.toEqual( [
				{ field: 'monei_cardholder_name', label: 'Cardholder Name' },
			] );
	} );

	// Bug: a refused submit locks the agent out (a flag or an error state left
	// set), or the retry never reaches the store. The server refuses the
	// postcode after the form is `processing`, so the first answer is
	// `submitted`; the MONEI payment page needs a real key (other suite).
	test( 'place_order reaches the store again after a refused submit', async ( {
		page,
	} ) => {
		writeGatewaySettings( { monei: CARD_REDIRECT } );
		const orderRequests = watchOrderRequests( page );
		await openCheckout( page );
		await selectGateway( page, 'monei' );
		await fillBilling( page, { billing_postcode: 'ABCDE' } );
		await waitForIdleCheckout( page );
		const ordersBefore = countOrders();

		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			SERVER_REFUSAL_STATUS
		);
		await expect(
			page.locator( '.woocommerce-NoticeGroup-checkout' )
		).toContainText( 'postcode' );
		expect( countOrders() ).toBe( ordersBefore );

		await page.locator( '#billing_postcode' ).fill( BILLING.postcode );
		await waitForIdleCheckout( page );
		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			'submitted'
		);
		await expect.poll( () => orderRequests.length ).toBe( 2 );
	} );

	// Bug: the opt-out leaks the tools, the origin-trial token, or `tools` in
	// the card frame. The setting-on load first shows that each one is there,
	// so the absence is not a page that never rendered.
	test( 'setting off: no checkout tools, no origin-trial meta, no tools in the card frame allow attribute', async ( {
		page,
	} ) => {
		const cardFrame = page.locator(
			'[id^="monei-card-number"] iframe[src*="inner-card-input"], #monei-card-input iframe[src*="inner-card-input"]'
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

	// Bug: the summary answers with the old total while the classic checkout
	// recalculates, during the request or in the 5 ms before it starts.
	test( 'summary during a shipping change waits for the new total', async ( {
		page,
	} ) => {
		const zoneId = addShippingZone( [ '5.00', '9.00' ] );
		const rate = ( index ) =>
			page.locator( 'input[name="shipping_method[0]"]' ).nth( index );
		try {
			await keepCheckoutAdapter( page );
			await openCheckout( page );
			expect( ( await readSummary( page ) ).amountTotal ).toBe( 2499 );

			await test.step( 'request in flight', async () => {
				const hold = await holdOrderReviewRequest( page );
				await rate( 1 ).check();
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
				await page.unrouteAll();
			} );

			await test.step( 'before the request starts', async () => {
				await waitForIdleCheckout( page );
				// The read runs in the same task as the change, before
				// WooCommerce's 5 ms timer sends the request.
				const total = await page.evaluate( async () => {
					document
						.querySelectorAll(
							'input[name="shipping_method[0]"]'
						)[ 0 ]
						.click();
					return ( await window.moneiTestAdapter.getCheckout() )
						.amountTotal;
				} );
				// 19.99 + 5.00.
				expect( total ).toBe( 2499 );
			} );
		} finally {
			removeShippingZone( zoneId );
		}
	} );

	// Bug: after a failed recalculation the summary shows the old total, or
	// keeps the agent waiting for the 10 s limit.
	test( 'summary after a failed recalculation answers at once', async ( {
		page,
	} ) => {
		const zoneId = addShippingZone( [ '5.00', '9.00' ] );
		try {
			await openCheckout( page );
			await page.route(
				'**/*wc-ajax=update_order_review*',
				( route ) => route.fulfill( { status: 500, body: '' } ),
				{ times: 1 }
			);
			const isFailed = page.waitForResponse( ( response ) =>
				response.url().includes( 'wc-ajax=update_order_review' )
			);
			await page
				.locator( 'input[name="shipping_method[0]"]' )
				.nth( 1 )
				.check();
			await isFailed;

			const startedAt = Date.now();
			expect( await readSummary( page ) ).toEqual( {
				error: 'The checkout could not be read. Use the page.',
			} );
			expect( Date.now() - startedAt ).toBeLessThan( 5000 );
		} finally {
			removeShippingZone( zoneId );
		}
	} );

	// Bug: a second submit while the MONEI card step tokenizes sends the
	// order twice, before WooCommerce marks the form `processing`.
	test( 'place_order refuses while the card token step runs', async ( {
		page,
	} ) => {
		writeGatewaySettings( { monei: CARD_REDIRECT } );
		await keepCheckoutAdapter( page );
		const orderRequests = watchOrderRequests( page );

		await openCheckout( page );
		await selectGateway( page, 'monei' );
		await fillBilling( page );
		await waitForIdleCheckout( page );

		expect(
			await page.evaluate( async () => {
				await window.moneiTestAdapter.getCheckout();
				// As monei-cc-classic.js marks the form while it tokenizes.
				document
					.querySelector( 'form.checkout' )
					.classList.add( 'monei-card-tokenizing' );
				return window.moneiTestAdapter.placeOrder( { method: 'card' } );
			} )
		).toEqual( {
			status: 'error',
			message: 'The store checkout is busy. Try again in a moment.',
		} );
		await page.waitForTimeout( 1000 );
		expect( orderRequests ).toEqual( [] );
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
		await selectGateway( page, 'bacs' );
		await waitForIdleCheckout( page );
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

test.describe( 'WebMCP checkout tools on the classic checkout, real MONEI key', () => {
	test.skip( ! isStoreSeeded(), NOT_SEEDED_SKIP_REASON );
	setUpSuite( { key: 'store' } );

	// Bug: a redirect method never reaches the MONEI payment page.
	test( 'place_order on a redirect method opens the MONEI payment page', async ( {
		page,
	} ) => {
		writeGatewaySettings( { monei: CARD_REDIRECT } );
		await openCheckout( page );
		await selectGateway( page, 'monei' );
		await fillBilling( page );
		await waitForIdleCheckout( page );

		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			'submitted'
		);
		await page.waitForURL( /^https:\/\/secure\.monei\.com\//, {
			timeout: 60000,
		} );
	} );

	// Bug: a refused submit locks the agent out, or the retry never reaches
	// the MONEI payment page.
	test( 'place_order works again after a refused submit', async ( {
		page,
	} ) => {
		writeGatewaySettings( { monei: CARD_REDIRECT } );
		await openCheckout( page );
		await selectGateway( page, 'monei' );
		await fillBilling( page, { billing_postcode: 'ABCDE' } );
		await waitForIdleCheckout( page );

		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			SERVER_REFUSAL_STATUS
		);
		await expect(
			page.locator( '.woocommerce-NoticeGroup-checkout' )
		).toContainText( 'postcode' );

		await page.locator( '#billing_postcode' ).fill( BILLING.postcode );
		await waitForIdleCheckout( page );
		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			'submitted'
		);
		await page.waitForURL( /^https:\/\/secure\.monei\.com\//, {
			timeout: 60000,
		} );
	} );

	// Bug: the card an agent fills never becomes a paid order, MONEI charges
	// another amount than the summary the agent confirmed, or the retry after a
	// refused order sends the used card token again and MONEI refuses it.
	test( 'place_order after fill_card pays the test order', async ( {
		page,
	} ) => {
		test.skip( ! supportsThreeDs(), THREE_DS_SKIP_REASON );
		writeGatewaySettings( { monei: CARD_SINGLE } );
		const orderRequests = watchOrderRequests( page );
		await openCheckout( page );
		await fillBilling( page, { billing_postcode: 'ABCDE' } );
		await waitForIdleCheckout( page );
		expect(
			await callTool( page, 'monei_select_payment_method', {
				method: 'card',
			} )
		).toHaveProperty( 'selected', 'card' );
		await page.locator( '#monei_cardholder_name' ).fill( CARDHOLDER_NAME );
		await waitForCardFields( page, 'single' );
		await fillCardWithTool( page );

		await test.step( 'the server refuses the postcode', async () => {
			expect(
				( await callTool( page, 'monei_place_order' ) ).status
			).toBe( SERVER_REFUSAL_STATUS );
			await expect(
				page.locator( '.woocommerce-NoticeGroup-checkout' )
			).toContainText( 'postcode' );
		} );

		await page.locator( '#billing_postcode' ).fill( BILLING.postcode );
		await waitForIdleCheckout( page );
		expect( await readSummary( page ) ).toMatchObject( {
			currency: 'EUR',
			amountTotal: 1999,
			selectedPaymentMethod: 'card',
			missing: [],
		} );
		expect( ( await callTool( page, 'monei_place_order' ) ).status ).toBe(
			'submitted'
		);
		await expect.poll( () => orderRequests.length ).toBe( 2 );
		const [ refusedToken, retryToken ] = orderRequests.map( ( form ) =>
			form.get( 'monei_payment_token' )
		);
		expect( refusedToken ).toBeTruthy();
		expect( retryToken ).toBeTruthy();
		// Not toBe(): a failure would print the token.
		expect(
			retryToken !== refusedToken,
			'the retry sends a new card token'
		).toBe( true );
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
