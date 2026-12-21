#!/usr/bin/env bash
# The "WebMCP for browser agents" setting over real HTTP.
# Off: each page that loads monei.js prints `disableWebMCP()` right after it, and no checkout tools adapter.
# On: no disable; the store checkout loads monei.js and the adapter, also when every MONEI method is a redirect,
# and order-pay and order-received never load the adapter. The adapter gets the MONEI test mode of the API key.
# It seeds a test key, the cached MONEI payment methods, the gateway settings, a customer, a product and an order,
# then deletes them. It writes the WordPress rewrite `.htaccess` when the tests WordPress has none, then deletes it.
# Run it in the wp-env tests environment only, never `cli`: the dev environment serves the tunnel shop.
# Activate WooCommerce and the plugin, and run `pnpm build`, first.
#
# Run: tests/wp-cli/webmcp-assets.sh [base URL, default http://localhost:8889]
set -euo pipefail

base="${1:-http://localhost:8889}"
if [[ ! "$base" =~ ^http://[^/]+/?$ ]]; then
	echo "webmcp assets: the base URL must be http://host[:port], not $base" >&2
	exit 1
fi
base="${base%/}"
work="$(mktemp -d)"
jar="$work/cookies"
# After `--`, so wp-env's own option parser leaves flags like `--format=json` to WP-CLI.
wp() {
	local status=0
	pnpm exec wp-env run tests-cli wp -- "$@" 2> "$work/wp-error" | tr -d '\r' || status=$?
	if [ "$status" -ne 0 ]; then
		echo "webmcp assets: wp $1 $2 failed: $(grep -v '^[ℹ✔]' "$work/wp-error" | grep . | tail -n 2 | tr '\n' ' ')" >&2
	fi
	return "$status"
}
# wp-env prints a blank line before the output.
wp_id() { wp "$@" | tr -d '[:space:]'; }
# A fixed id: the cached payment methods are keyed by the account id.
account_id='00000000-0000-4000-8000-00000000wmcp'
gateways=(monei monei_bizum monei_paypal monei_mbway monei_multibanco monei_apple_google)
owned=(monei_test_apikey monei_test_accountid monei_webmcp_enabled)
for gateway in "${gateways[@]}"; do
	owned+=("woocommerce_${gateway}_settings")
done
# Store options the test changes and puts back. Their saved values, as JSON, null when absent.
restored=(woocommerce_currency woocommerce_coming_soon monei_apikey_mode monei_live_apikey monei_live_accountid)
saved=""
product_id=""
user_id=""
order_id=""
htaccess=""

install="$(pnpm exec wp-env status --json 2> /dev/null | node -p 'JSON.parse(require("fs").readFileSync(0)).installPath')"
root=""
for dir in "$install"/tests-*/; do
	if [ -f "$dir/wp-load.php" ]; then
		root="${dir%/}"
	fi
done
if [ -z "$root" ]; then
	echo "webmcp assets: no tests WordPress root under $install" >&2
	exit 1
fi
# php_list <names...>: a PHP array literal of the names.
php_list() { printf "array( %s )" "$(printf "'%s', " "$@")"; }
leftover="$(wp eval "
	\$found = array_filter( $(php_list "${owned[@]}"), function ( \$name ) { return false !== get_option( \$name ); } );
	if ( get_user_by( 'login', 'webmcp-buyer' ) ) {
		\$found[] = 'user webmcp-buyer';
	}
	echo implode( ' ', \$found );
" | tr -d '\n')"
if [ -n "$leftover" ]; then
	echo "webmcp assets: $leftover exists; this script only seeds a shop without MONEI settings" >&2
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
	" > /dev/null || true
	if [ -n "$order_id" ]; then
		wp eval "wc_get_order( $order_id )->delete( true );" > /dev/null || true
	fi
	if [ -n "$product_id" ]; then
		wp post delete "$product_id" --force > /dev/null || true
	fi
	if [ -n "$user_id" ]; then
		wp user delete "$user_id" --yes > /dev/null || true
	fi
	if [ -n "$htaccess" ]; then
		rm -f "$htaccess"
	fi
	rm -rf "$work"
}
trap cleanup EXIT

if [ ! -e "$root/.htaccess" ]; then
	htaccess="$root/.htaccess"
	cat > "$htaccess" << 'EOF'
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
EOF
fi

wp option update woocommerce_currency EUR > /dev/null
wp option update woocommerce_coming_soon no > /dev/null
wp option update monei_apikey_mode test > /dev/null
wp option update monei_test_apikey pk_test_00000000000000000000000000000000 > /dev/null
wp option update monei_test_accountid "$account_id" > /dev/null
# Live on the same account, so the same cached payment methods make the gateways available in live mode.
wp option update monei_live_apikey pk_live_00000000000000000000000000000000 > /dev/null
wp option update monei_live_accountid "$account_id" > /dev/null
wp option delete monei_payment_methods_backoff > /dev/null || true
# With the cached answer the gateways never call MONEI with the fake key.
wp eval "
	\$country = WC()->countries->get_base_country();
	\$data    = array(
		'paymentMethods' => array( 'card', 'bizum', 'paypal', 'mbway', 'multibanco', 'applePay', 'googlePay' ),
		'metadata'       => array(
			'mbway'      => array( 'countries' => array( \$country ) ),
			'multibanco' => array( 'countries' => array( \$country ) ),
		),
	);
	\$key     = 'payment_methods_' . md5( '$account_id' );
	set_transient( \$key, \$data, DAY_IN_SECONDS );
	set_transient( \$key . '_last_ok', \$data, DAY_IN_SECONDS );
" > /dev/null

# settings <json>: each gateway's whole settings array, keyed by gateway id. Not `wp option update`: a read
# filter adds keys to some gateway settings, so an unchanged value reads as changed and the update fails.
settings() {
	wp eval "foreach ( json_decode( '$1', true ) as \$id => \$value ) { update_option( \"woocommerce_{\$id}_settings\", \$value ); }" > /dev/null
}
# Embedded card with saved cards (add payment method page), Apple Pay and Google Pay express on every page.
seed_embedded() {
	settings '{
		"monei": {"enabled": "yes", "mode": "no", "tokenization": "yes"},
		"monei_bizum": {"enabled": "yes", "mode": "no"},
		"monei_paypal": {"enabled": "no"},
		"monei_mbway": {"enabled": "no"},
		"monei_multibanco": {"enabled": "no"},
		"monei_apple_google": {"enabled": "yes", "express_enabled": "yes", "express_locations": ["product", "cart", "checkout"]}
	}'
}
seed_redirect_only() {
	settings '{
		"monei": {"enabled": "yes", "mode": "yes", "tokenization": "no"},
		"monei_bizum": {"enabled": "yes", "mode": "yes"},
		"monei_paypal": {"enabled": "no"},
		"monei_mbway": {"enabled": "yes"},
		"monei_multibanco": {"enabled": "yes"},
		"monei_apple_google": {"enabled": "no"}
	}'
}

product_id="$(wp_id eval '
	$product = new WC_Product_Simple();
	$product->set_name( "WebMCP test product" );
	$product->set_regular_price( "19.99" );
	$product->set_status( "publish" );
	echo $product->save();
')"
password="$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
user_id="$(wp_id user create webmcp-buyer webmcp-buyer@example.test --role=customer --user_pass="$password" --porcelain)"
order_id="$(wp_id eval "
	\$order = wc_create_order( array( 'customer_id' => $user_id ) );
	\$order->add_product( wc_get_product( $product_id ), 1 );
	\$order->set_billing_email( 'webmcp-buyer@example.test' );
	\$order->calculate_totals();
	\$order->save();
	echo \$order->get_id();
")"
# A fresh install has no WooCommerce `/checkout/` rewrite until the rules are flushed.
wp rewrite flush > /dev/null
read -r checkout_url pay_url received_url add_method_url product_url <<< "$(wp eval "
	\$order = wc_get_order( $order_id );
	echo implode( ' ', array(
		wc_get_checkout_url(),
		\$order->get_checkout_payment_url(),
		\$order->get_checkout_order_received_url(),
		wc_get_endpoint_url( 'add-payment-method', '', wc_get_page_permalink( 'myaccount' ) ),
		get_permalink( $product_id ),
	) );
" | tr '\n' ' ')"

curl -s -c "$jar" -o /dev/null "$base/wp-login.php"
curl -s -b "$jar" -c "$jar" -o /dev/null \
	--data-urlencode 'log=webmcp-buyer' --data-urlencode "pwd=$password" \
	--data-urlencode 'testcookie=1' --data-urlencode 'wp-submit=Log In' "$base/wp-login.php"
if ! grep -q wordpress_logged_in "$jar"; then
	echo 'webmcp assets: the customer login failed' >&2
	exit 1
fi
curl -s -b "$jar" -c "$jar" -o /dev/null "$base/?add-to-cart=$product_id"

fails=()
# fetch <name> <url>: the page as the logged-in customer with the cart, into $work/<name>.
fetch() {
	local code
	code="$(curl -s -b "$jar" -c "$jar" -o "$work/$1" -w '%{http_code}' "$2")"
	[ "$code" = 200 ] || fails+=("$1 answers $code")
}
# has <name> <text> <what>: a marker of the real page, so an empty cart, login or email-check page cannot pass.
has() { grep -qF -- "$2" "$work/$1" || fails+=("$1 has no $3"); }
lacks() { ! grep -qF -- "$2" "$work/$1" || fails+=("$1 has $3"); }
# The disable is the `after` script of the `monei` handle: it runs as soon as monei.js loads, before any MONEI
# component renders.
has_disable_after_monei() {
	local after
	after="$(grep -A2 'id="monei-js-after"' "$work/$1" || true)"
	[[ "$after" == *'window.monei.disableWebMCP()'* ]] || fails+=("$1 has no disableWebMCP() after monei.js")
}

adapter='id="monei-checkout-tools-js"'
monei_tag='id="monei-js"'

# Setting off.
seed_embedded
wp option update monei_webmcp_enabled no > /dev/null
fetch off-checkout "$checkout_url"
has off-checkout 'wp-block-woocommerce-checkout' 'Blocks checkout'
fetch off-pay "$pay_url"
has off-pay 'id="order_review"' 'order-pay form'
fetch off-add-method "$add_method_url"
has off-add-method 'id="add_payment_method"' 'add payment method form'
fetch off-product "$product_url"
has off-product 'data-monei-express-location="product"' 'express buttons'
for page in off-checkout off-pay off-add-method off-product; do
	has "$page" "$monei_tag" 'monei.js tag'
	has_disable_after_monei "$page"
	lacks "$page" "$adapter" 'the checkout tools adapter'
done

# Setting on: an absent option is on.
wp option delete monei_webmcp_enabled > /dev/null
fetch on-checkout "$checkout_url"
has on-checkout 'wp-block-woocommerce-checkout' 'Blocks checkout'
has on-checkout "$monei_tag" 'monei.js tag'
lacks on-checkout 'id="monei-js-after"' 'an inline script after monei.js'
lacks on-checkout 'disableWebMCP' 'disableWebMCP'

# Setting on, every MONEI method a redirect.
seed_redirect_only
wp option update monei_webmcp_enabled yes > /dev/null
fetch redirect-checkout "$checkout_url"
has redirect-checkout 'wp-block-woocommerce-checkout' 'Blocks checkout'
has redirect-checkout "$monei_tag" 'monei.js tag'
has redirect-checkout "$adapter" 'checkout tools adapter'
fetch redirect-pay "$pay_url"
has redirect-pay 'id="order_review"' 'order-pay form'
lacks redirect-pay "$adapter" 'the checkout tools adapter'
fetch redirect-received "$received_url"
has redirect-received 'woocommerce-order-received' 'order-received body class'
# A classic theme prints <strong>ID</strong>, the order confirmation block <span ...>ID</span>.
has redirect-received ">$order_id</" 'order number'
lacks redirect-received "$adapter" 'the checkout tools adapter'

# Test mode reaches the adapter as a JSON boolean, before it runs. Agents refuse a sandbox order they cannot
# tell is a test (ChatGPT, 2026-12-21).
test_mode_data='window.moneiCheckoutTools = {"testMode":true};'
has redirect-checkout "$test_mode_data" 'testMode true'
wp option update monei_apikey_mode live > /dev/null
# The order-received page emptied the cart.
curl -s -b "$jar" -c "$jar" -o /dev/null "$base/?add-to-cart=$product_id"
fetch live-checkout "$checkout_url"
has live-checkout 'wp-block-woocommerce-checkout' 'Blocks checkout'
has live-checkout "$adapter" 'checkout tools adapter'
has live-checkout 'window.moneiCheckoutTools = {"testMode":false};' 'testMode false'

if [ ${#fails[@]} -gt 0 ]; then
	printf 'webmcp assets: %s\n' "${fails[@]}" >&2
	exit 1
fi
echo 'webmcp assets: off disables WebMCP after monei.js on every page; on loads the adapter on the store checkout only, with the test mode'
