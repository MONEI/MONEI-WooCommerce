<?php
/**
 * An express order of a YITH subscription: Apple Pay / Google Pay goes on to the payment, because the plugin can
 * charge its renewals. PayPal is refused before the payment, because nothing would charge its renewals.
 * WooCommerce Subscriptions throws an exception for a buyer without an account: the request must still answer with a
 * message for the buyer, not with a fatal error.
 *
 * YITH is not installed here: the check defines the class and the function that the plugin looks for. A closed proxy
 * port stops each call to MONEI, so an order that is not refused ends in `payment_failed`.
 *
 * Run: pnpm exec wp-env run tests-cli --env-cwd=wp-content/plugins/$(basename "$PWD") wp eval-file tests/wp-cli/express-subscription.php
 */

use Monei\Core\ContainerProvider;
use Monei\Services\express\ExpressCheckoutAjaxHandler;

// The plugin builds its gateways while WordPress loads, so the second process gets this part before WordPress.
if ( ! function_exists( 'add_filter' ) ) {
	class YITH_WC_Subscription {}
	function ywsbs_is_an_order_with_subscription( $order_id ) {
		return true;
	}

	// The HTTP client of the SDK reads $_SERVER before getenv(). A proxy exception of the container must not open the way.
	foreach ( array( 'NO_PROXY', 'no_proxy' ) as $name ) {
		putenv( $name );
		unset( $_SERVER[ $name ] );
	}
	$_SERVER['HTTPS_PROXY'] = 'http://127.0.0.1:9';
	putenv( 'HTTPS_PROXY=http://127.0.0.1:9' );

	$settings = array(
		'enabled'           => 'yes',
		'express_enabled'   => 'yes',
		'express_locations' => array( 'cart' ),
	);
	WP_CLI::add_wp_hook( 'pre_option_woocommerce_monei_apple_google_settings', fn() => $settings );
	WP_CLI::add_wp_hook( 'pre_option_woocommerce_monei_paypal_settings', fn() => $settings );
	WP_CLI::add_wp_hook( 'pre_option_monei_apikey_mode', fn() => 'test' );
	WP_CLI::add_wp_hook( 'pre_option_monei_test_apikey', fn() => 'pk_test_express_subscription' );
	WP_CLI::add_wp_hook( 'pre_wp_mail', fn() => true );
	return;
}

if ( 'request' !== ( $args[0] ?? null ) ) {
	if ( class_exists( 'YITH_WC_Subscription' ) ) {
		WP_CLI::error( 'express subscription: turn YITH WooCommerce Subscription off for this check' );
	}
	WP_CLI::runcommand( 'eval-file ' . __FILE__ . ' request --require=' . __FILE__ );
	return;
}

// wp_send_json() ends an AJAX request with wp_die().
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter(
	'wp_die_ajax_handler',
	fn() => function () {
		throw new RuntimeException( 'request ended' );
	}
);

wc_load_cart();
$product = new WC_Product_Simple();
$product->set_name( 'Express subscription' );
$product->set_regular_price( '10' );
$product->set_virtual( true );
$product->save();
$handler = ContainerProvider::getContainer()->get( ExpressCheckoutAjaxHandler::class );
$codes   = array();
try {
	foreach ( array( 'card', 'paypal', 'guest' ) as $case ) {
		if ( 'guest' === $case ) {
			add_action(
				'woocommerce_checkout_order_processed',
				function () {
					throw new Exception( 'Invalid subscription customer_id.' );
				}
			);
		}
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product->get_id() );
		$_POST = array(
			'security'                    => wp_create_nonce( ExpressCheckoutAjaxHandler::NONCE_ACTION ),
			'location'                    => 'cart',
			'payment_method'              => 'paypal' === $case ? 'paypal' : 'card',
			'monei_payment_request_token' => 'token',
			'session_id'                  => (string) WC()->session->get_customer_id(),
			'final_amount'                => '1000',
			'billing'                     => array(
				'name'    => 'Ada Lovelace',
				'email'   => 'ada@example.com',
				'address' => array(
					'line1'   => 'Calle Mayor 1',
					'city'    => 'Madrid',
					'zip'     => '28013',
					'country' => 'ES',
				),
			),
		);
		$_REQUEST = $_POST;
		ob_start();
		try {
			$handler->ajax_create_order();
		} catch ( RuntimeException $e ) {
			unset( $e );
		}
		$answer         = json_decode( (string) ob_get_clean(), true );
		$codes[ $case ] = $answer['data']['code'] ?? $answer;
	}
} finally {
	foreach ( wc_get_orders( array( 'billing_email' => 'ada@example.com' ) ) as $order ) {
		$order->delete( true );
	}
	$product->delete( true );
	WC()->cart->empty_cart();
}

$expected = array(
	'card'   => 'payment_failed',
	'paypal' => 'subscription_unsupported',
	'guest'  => 'order_failed',
);
if ( $expected !== $codes ) {
	WP_CLI::error( 'express subscription: ' . wp_json_encode( $codes ) . ', expected ' . wp_json_encode( $expected ) );
}
WP_CLI::success( 'express subscription: Apple Pay / Google Pay goes to the payment, PayPal and a guest are refused' );
