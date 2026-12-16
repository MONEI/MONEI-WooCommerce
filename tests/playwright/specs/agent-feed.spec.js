const zlib = require( 'zlib' );
const { test, expect } = require( '@playwright/test' );
const {
	activatePluginUnderTest,
	readOptions,
	toPhpValue,
	writeOptions,
	wpCli,
} = require( '../utils/wp-cli' );

/**
 * The agent feed prices a sale on the same tax basis as the charge.
 *
 * ⚠️ Why this is an E2E test: the unit tests run against a stub of
 * `wc_get_price_to_display()`. Only real WooCommerce says what that function
 * does with a `price` arg under a tax rate and a tax-inclusive shop display. A
 * stub that drifts from it would keep the unit tests green while the feed sends
 * `price` and `sale_price` on different tax bases.
 *
 * It needs no MONEI key and no seed: it saves every option it changes and puts
 * it back, so the other specs keep their untaxed store.
 */

const OPTIONS = [
	'woocommerce_currency',
	'woocommerce_default_country',
	'woocommerce_prices_include_tax',
	'woocommerce_calc_taxes',
	'woocommerce_tax_display_shop',
	'monei_agent_enabled',
	'monei_agent_registration_test',
	// The feed serves the registration of the selected mode.
	'monei_apikey_mode',
];

const AGENT_SHOP_ID = 'e2e-agent-feed';
// A class of its own: in the standard class a store's own rate of the same
// priority would win over the spec's wildcard rate.
const TAX_CLASS = { name: 'E2E agent feed', slug: 'e2e-agent-feed' };

const DELETE_FEED_CACHE =
	"delete_transient( 'monei_agent_feed' ); delete_transient( 'monei_agent_feed_stale' );";

/**
 * Read the options this spec changes.
 * @return {Object} Option name to value, or null when absent
 */
const readSavedOptions = () => {
	const saved = readOptions( OPTIONS );
	// A fake left by an interrupted run is not the shop's own value. The tax
	// options it left look like the shop's own, so they cannot be skipped.
	if ( saved.monei_agent_registration_test?.agentShopId === AGENT_SHOP_ID ) {
		saved.monei_agent_registration_test = null;
	}
	return saved;
};

/**
 * Parse a feed body, gzipped (contract v1.2 route) or plain JSON Lines (7.6.0).
 * @param {import('@playwright/test').APIResponse} response - Feed response
 * @return {Promise<Object[]>} Feed rows
 */
const readFeedRows = async ( response ) => {
	const body = await response.body();
	const isGzip = ( response.headers()[ 'content-type' ] || '' ).startsWith(
		'application/gzip'
	);
	return ( isGzip ? zlib.gunzipSync( body ) : body )
		.toString( 'utf8' )
		.split( '\n' )
		.filter( Boolean )
		.map( ( line ) => JSON.parse( line ) );
};

let savedOptions;
let imageId;
let productId;

test.describe( 'Agent feed price basis', () => {
	test.beforeAll( () => {
		// A fresh wp-env activates nothing; the seed is what normally does this.
		activatePluginUnderTest();
		savedOptions = readSavedOptions();

		// Deleting a class deletes its rates, so a class left by an interrupted
		// run cannot add a second 21 %.
		wpCli( [
			'eval',
			`$class = ${ toPhpValue( TAX_CLASS ) };` +
				"WC_Tax::delete_tax_class_by( 'slug', $class['slug'] );" +
				"$created = WC_Tax::create_tax_class( $class['name'], $class['slug'] );" +
				'if ( is_wp_error( $created ) ) { WP_CLI::error( $created->get_error_message() ); }' +
				"WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => '', 'tax_rate_state' => '', 'tax_rate' => '21.0000', 'tax_rate_name' => $class['name'], 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 0, 'tax_rate_class' => $class['slug'] ) );",
		] );

		writeOptions( {
			woocommerce_currency: 'EUR',
			woocommerce_default_country: 'ES:M',
			woocommerce_prices_include_tax: 'no',
			woocommerce_calc_taxes: 'yes',
			woocommerce_tax_display_shop: 'incl',
			monei_agent_enabled: 'yes',
			monei_agent_registration_test: {
				agentShopId: AGENT_SHOP_ID,
				enabled: true,
			},
			monei_apikey_mode: 'test',
		} );

		// The feed drops a row without an image URL. wp-env leaves
		// `woocommerce_placeholder_image` at 0 because its CLI container cannot
		// write `wp-content/uploads`, so the spec adds an attachment record. The
		// feed needs only its URL, not the file.
		imageId = wpCli( [
			'eval',
			"echo wp_insert_attachment( array( 'post_mime_type' => 'image/webp', 'post_title' => 'E2E agent feed', 'post_status' => 'inherit' ), 'e2e-agent-feed.webp' );",
		] );
		// Fails here with the cause, not later as "no row".
		const image = wpCli( [
			'eval',
			`echo (string) wp_get_attachment_image_url( ${ Number(
				imageId
			) }, 'full' );`,
		] );
		expect( image, 'product image URL' ).toBeTruthy();

		productId = wpCli( [
			'eval',
			'$product = new WC_Product_Simple();' +
				"$product->set_name( 'E2E agent feed sale' );" +
				"$product->set_status( 'publish' );" +
				"$product->set_regular_price( '3.00' );" +
				"$product->set_sale_price( '2.00' );" +
				`$product->set_tax_class( ${ toPhpValue(
					TAX_CLASS.slug
				) } );` +
				`$product->set_image_id( ${ Number( imageId ) } );` +
				'echo $product->save();' +
				DELETE_FEED_CACHE,
		] );
	} );

	test.afterAll( () => {
		try {
			wpCli( [
				'eval',
				`$cleanup = ${ toPhpValue( {
					productId: Number( productId ) || 0,
					imageId: Number( imageId ) || 0,
					taxClassSlug: TAX_CLASS.slug,
				} ) };` +
					"if ( $cleanup['productId'] ) { wp_delete_post( $cleanup['productId'], true ); }" +
					"if ( $cleanup['imageId'] ) { wp_delete_attachment( $cleanup['imageId'], true ); }" +
					"WC_Tax::delete_tax_class_by( 'slug', $cleanup['taxClassSlug'] );" +
					DELETE_FEED_CACHE,
			] );
		} finally {
			if ( savedOptions ) {
				writeOptions( savedOptions );
			}
		}
	} );

	test( 'sends the taxed regular price as price and the taxed sale as sale_price', async ( {
		request,
	} ) => {
		const feedUrl = wpCli( [
			'eval',
			'echo \\Monei\\Services\\agent\\AgentRoutes::feed_url();',
		] );

		const response = await request.get( feedUrl );
		expect( response.status() ).toBe( 200 );

		const row = ( await readFeedRows( response ) ).find(
			( candidate ) => candidate.item_id === productId
		);

		// 3.00 and 2.00 excluding tax, shown with 21 % tax.
		expect( row ).toMatchObject( {
			price: '3.63 EUR',
			sale_price: '2.42 EUR',
		} );
	} );
} );
