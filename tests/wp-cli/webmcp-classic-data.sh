#!/usr/bin/env bash
# The data element of the classic checkout tools adapter, over real HTTP.
# The amounts are what the gateway charges for the cart, the element refreshes with the review table after a
# shipping change, stays with an empty payment method list when no MONEI method is available, and a product
# name cannot break out of it.
# It seeds a test key, the cached MONEI payment methods, the gateway settings, a tax rate, a shipping zone, two
# products and a page with [woocommerce_checkout], then deletes them. It writes the WordPress rewrite
# `.htaccess` when the tests WordPress has none, then deletes it.
# Run it in the wp-env tests environment only, never `cli`. Activate WooCommerce and the plugin first.
#
# Run: tests/wp-cli/webmcp-classic-data.sh [base URL, default http://localhost:8889]
set -euo pipefail

test_name='webmcp classic data'
# A fixed id: the cached payment methods are keyed by the account id.
account_id='00000000-0000-4000-8000-00000wmcpcls'
# shellcheck source=tests/wp-cli/webmcp-common.sh
source "$(dirname "$0")/webmcp-common.sh"

owned=(monei_test_apikey monei_test_accountid woocommerce_monei_settings woocommerce_monei_bizum_settings)
# Store options the test changes and puts back. Their saved values, as JSON, null when absent.
restored=(
	woocommerce_currency woocommerce_coming_soon woocommerce_default_country woocommerce_default_customer_address
	woocommerce_calc_taxes woocommerce_prices_include_tax woocommerce_tax_display_cart woocommerce_price_num_decimals
	woocommerce_tax_round_at_subtotal
	monei_apikey_mode monei_live_apikey monei_live_accountid monei_webmcp_enabled
)
saved=""
product_id=""
script_product_id=""
page_id=""
tax_rate_id=""
zone_id=""

leftover="$(wp eval "
	echo implode( ' ', array_filter( $(php_list "${owned[@]}"), function ( \$name ) { return false !== get_option( \$name ); } ) );
" | tr -d '\n')"
if [ -n "$leftover" ]; then
	echo "$test_name: $leftover exists; this script only seeds a shop without MONEI settings" >&2
	exit 1
fi
saved="$(wp eval "
	\$saved = array();
	foreach ( $(php_list "${restored[@]}") as \$name ) {
		\$saved[ \$name ] = get_option( \$name, null );
	}
	echo wp_json_encode( \$saved );
" | tr -d '\n')"

cleanup() {
	wp eval "
		foreach ( $(php_list "${owned[@]}" monei_payment_methods_backoff) as \$name ) {
			delete_option( \$name );
		}
		\$key = 'payment_methods_' . md5( '$account_id' );
		delete_transient( \$key );
		delete_transient( \$key . '_last_ok' );
		foreach ( json_decode( '$saved', true ) as \$name => \$value ) {
			null === \$value ? delete_option( \$name ) : update_option( \$name, \$value );
		}
		if ( '$tax_rate_id' ) {
			WC_Tax::_delete_tax_rate( (int) '$tax_rate_id' );
		}
		if ( '$zone_id' ) {
			WC_Shipping_Zones::delete_zone( (int) '$zone_id' );
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	" > /dev/null || true
	for id in $product_id $script_product_id $page_id; do
		wp post delete "$id" --force > /dev/null || true
	done
	cleanup_common
}
trap cleanup EXIT

write_htaccess

wp eval "
	update_option( 'woocommerce_currency', 'EUR' );
	update_option( 'woocommerce_coming_soon', 'no' );
	update_option( 'woocommerce_default_country', 'ES:M' );
	update_option( 'woocommerce_default_customer_address', 'base' );
	update_option( 'woocommerce_calc_taxes', 'yes' );
	update_option( 'woocommerce_prices_include_tax', 'no' );
	update_option( 'woocommerce_tax_display_cart', 'excl' );
	update_option( 'woocommerce_price_num_decimals', '2' );
	// Line taxes keep 4 decimals (4.1979); the Store API rounds each part for Blocks.
	update_option( 'woocommerce_tax_round_at_subtotal', 'yes' );
	delete_option( 'monei_webmcp_enabled' );
	update_option( 'woocommerce_monei_settings', array( 'enabled' => 'yes', 'mode' => 'yes', 'tokenization' => 'no' ) );
	update_option( 'woocommerce_monei_bizum_settings', array( 'enabled' => 'yes', 'mode' => 'no' ) );
" > /dev/null
seed_fake_key

tax_rate_id="$(wp_id eval "echo WC_Tax::_insert_tax_rate( array(
	'tax_rate_country' => '', 'tax_rate_state' => '', 'tax_rate' => '21.0000', 'tax_rate_name' => 'WebMCP classic',
	'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 0, 'tax_rate_class' => '',
) );")"
# Two flat rates, 5.00 then 9.00; the first is the default.
read -r zone_id _ rate_9 <<< "$(wp eval "
	\$zone = new WC_Shipping_Zone();
	\$zone->set_zone_name( 'WebMCP classic' );
	\$zone->add_location( 'ES', 'country' );
	\$zone->save();
	\$rates = array();
	foreach ( array( '5.00', '9.00' ) as \$cost ) {
		\$instance = \$zone->add_shipping_method( 'flat_rate' );
		update_option( 'woocommerce_flat_rate_' . \$instance . '_settings', array( 'title' => 'Flat ' . \$cost, 'tax_status' => 'taxable', 'cost' => \$cost ) );
		\$rates[] = 'flat_rate:' . \$instance;
	}
	WC_Cache_Helper::get_transient_version( 'shipping', true );
	echo \$zone->get_id() . ' ' . implode( ' ', \$rates );
" | tr '\n' ' ')"
product_id="$(wp_id eval '
	$product = new WC_Product_Simple();
	$product->set_name( "WebMCP classic product" );
	$product->set_regular_price( "19.99" );
	$product->set_status( "publish" );
	echo $product->save();
')"
script_name='</script><script>x=1</script>'
# As an admin, who may save HTML in a product name (unfiltered_html).
script_product_id="$(wp_id eval --user=admin "
	\$product = new WC_Product_Simple();
	\$product->set_name( '$script_name' );
	\$product->set_regular_price( '1.00' );
	\$product->set_status( 'publish' );
	echo \$product->save();
")"
read -r page_id page_url <<< "$(wp eval "
	\$id = wp_insert_post( array( 'post_title' => 'WebMCP classic checkout', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => '[woocommerce_checkout]' ) );
	echo \$id . ' ' . get_permalink( \$id );
" | tr '\n' ' ')"

fails=()
# open_checkout <name> <product id>: a new session with the product in the cart, then the checkout page.
open_checkout() {
	local code
	curl -s -c "$work/$1.jar" -o /dev/null "$base/?add-to-cart=$2"
	code="$(curl -s -b "$work/$1.jar" -c "$work/$1.jar" -o "$work/$1.html" -w '%{http_code}' "$page_url")"
	[ "$code" = 200 ] || fails+=("$1 checkout answers $code")
	grep -qF 'id="order_review"' "$work/$1.html" || fails+=("$1 checkout has no review form")
}
# check <file> <expected JSON> <what>: the file holds exactly one data element, its JSON parses and has the
# expected fields. A file that is JSON is an update_order_review answer: the element is in its review table.
check() {
	local result
	result="$(node -e '
		const fs = require( "fs" );
		let html = fs.readFileSync( process.argv[ 1 ], "utf8" );
		try {
			html = JSON.parse( html ).fragments[ ".woocommerce-checkout-review-order-table" ];
		} catch ( error ) {}
		const open = "<script type=\"application/json\" id=\"monei-checkout-tools-data\">";
		const parts = html.split( open );
		if ( parts.length !== 2 ) {
			console.log( `${ parts.length - 1 } data elements` );
			process.exit();
		}
		let data;
		try {
			data = JSON.parse( parts[ 1 ].slice( 0, parts[ 1 ].indexOf( "</script>" ) ) );
		} catch ( error ) {
			console.log( `a data element that is not JSON: ${ error.message }` );
			process.exit();
		}
		const expected = JSON.parse( process.argv[ 2 ] );
		const wrong = Object.keys( expected ).filter(
			( key ) => JSON.stringify( data[ key ] ) !== JSON.stringify( expected[ key ] )
		);
		if ( wrong.length ) {
			console.log( wrong.map( ( key ) => `${ key } ${ JSON.stringify( data[ key ] ) }` ).join( ", " ) );
		}
	' "$1" "$2")"
	[ -z "$result" ] || fails+=("$3: $result")
}

# 19.99 + 21 % tax (4.1979, shown as 4.20) + 5.00 shipping + 1.05 shipping tax. The same cart on Blocks
# reports the same amounts (webmcp-checkout-tools-blocks.spec.js): the line is 2419, not the truncated 2418.
open_checkout cart "$product_id"
check "$work/cart.html" '{
	"currency": "EUR", "amountTotal": 3024, "amountShipping": 605, "amountTax": 525,
	"lineItems": [{"name": "WebMCP classic product", "quantity": 1, "amountTotal": 2419}]
}' 'checkout with the 5.00 rate'

# The rate change as the classic checkout sends it.
nonce="$(grep -o '"update_order_review_nonce":"[0-9a-f]*"' "$work/cart.html" | cut -d'"' -f4)"
if [ -z "$nonce" ]; then
	fails+=('checkout has no update_order_review nonce')
fi
code="$(curl -s -b "$work/cart.jar" -c "$work/cart.jar" -o "$work/update.json" -w '%{http_code}' \
	--data-urlencode "security=$nonce" --data-urlencode 'payment_method=monei' \
	--data-urlencode 'country=ES' --data-urlencode 'state=M' --data-urlencode 'postcode=28013' \
	--data-urlencode 'city=Madrid' --data-urlencode 'address=Calle Mayor 1' --data-urlencode 'has_full_address=true' \
	--data-urlencode "shipping_method[0]=$rate_9" --data-urlencode 'post_data=' \
	"$base/?wc-ajax=update_order_review")"
[ "$code" = 200 ] || fails+=("update_order_review answers $code")
# 19.99 + 4.20 + 9.00 + 1.89.
check "$work/update.json" '{"amountTotal": 3508, "amountShipping": 1089}' 'update_order_review with the 9.00 rate'

# An address change that leaves no MONEI method available: the data stays, with no payment method, so an
# agent can still read the checkout.
wp eval "
	\$data = array(
		'paymentMethods' => array( 'card', 'bizum' ),
		'metadata'       => array(
			'card'  => array( 'countries' => array( 'ES' ) ),
			'bizum' => array( 'countries' => array( 'ES' ) ),
		),
	);
	\$key  = 'payment_methods_' . md5( '$account_id' );
	set_transient( \$key, \$data, DAY_IN_SECONDS );
	set_transient( \$key . '_last_ok', \$data, DAY_IN_SECONDS );
" > /dev/null
code="$(curl -s -b "$work/cart.jar" -c "$work/cart.jar" -o "$work/abroad.json" -w '%{http_code}' \
	--data-urlencode "security=$nonce" --data-urlencode 'payment_method=monei' \
	--data-urlencode 'country=PT' --data-urlencode 'postcode=1100-148' --data-urlencode 'city=Lisboa' \
	--data-urlencode 'address=Rua Augusta 1' --data-urlencode 'has_full_address=true' --data-urlencode 'post_data=' \
	"$base/?wc-ajax=update_order_review")"
[ "$code" = 200 ] || fails+=("update_order_review to PT answers $code")
check "$work/abroad.json" '{"currency": "EUR", "paymentMethods": []}' 'update_order_review with no MONEI method available'

# A name that would close a plain <script> element.
stored_name="$(wp post get "$script_product_id" --field=post_title)"
stored_name="${stored_name#$'\n'}"
if [ "$stored_name" != "$script_name" ]; then
	fails+=("the stored product name is $stored_name, so the break-out is not tested")
fi
open_checkout script "$script_product_id"
check "$work/script.html" "$(node -p 'JSON.stringify( { lineItems: [ { name: process.argv[ 1 ], quantity: 1, amountTotal: 121 } ] } )' "$script_name")" \
	'checkout with a </script> product name'

if [ ${#fails[@]} -gt 0 ]; then
	printf "$test_name: %s\n" "${fails[@]}" >&2
	exit 1
fi
echo "$test_name: the amounts equal the charge, refresh after a shipping change, stay with no MONEI method available, and a product name stays inside the element"
