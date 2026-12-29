<?php
/**
 * An express order of a subscription goes to the payment only when the plugin can charge its renewals, the buyer has the
 * account that the shop asks for, and the order total is still the amount that the buyer approved in the wallet. Each
 * other order is refused with a message for the buyer, before the payment.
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
$gateway = WC()->payment_gateways()->payment_gateways()['monei_apple_google'];
/** @var ArrayObject<string, mixed> $state The running case and its order. */
$state   = new ArrayObject();
add_filter(
	'pre_option_woocommerce_enable_guest_checkout',
	function () use ( $state ) {
		return 'account needed' === $state['case'] ? 'no' : 'yes';
	}
);
add_filter(
	'woocommerce_available_payment_gateways',
	function () use ( $state, $gateway ) {
		return 'not offered' === $state['case'] ? array() : array( $gateway->id => $gateway );
	}
);
add_action(
	'woocommerce_checkout_order_processed',
	function ( $order_id ) use ( $state ) {
		$state['order'] = $order_id;
		// YITH empties and restores the cart here, and that clears the key.
		WC()->session->set( 'order_awaiting_payment', null );
		if ( 'plugin error' === $state['case'] ) {
			throw new TypeError( 'Invalid subscription customer_id.' );
		}
		if ( 'new total' === $state['case'] ) {
			$order = wc_get_order( $order_id );
			$order->set_total( 12 );
			$order->save();
		}
	}
);

$expected = array(
	'card'           => 'payment_failed',
	'paypal'         => 'subscription_unsupported',
	'not offered'    => 'subscription_unsupported',
	'account needed' => 'subscription_unsupported',
	'new total'      => 'amount_mismatch',
	'plugin error'   => 'order_failed',
);
$codes    = array();
$statuses = array();
$awaiting = null;
try {
	foreach ( array_keys( $expected ) as $case ) {
		$state['case'] = $case;
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product->get_id() );
		$_POST    = array(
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
		$answer            = json_decode( (string) ob_get_clean(), true );
		$codes[ $case ]    = $answer['data']['code'] ?? $answer;
		$statuses[ $case ] = wc_get_order( $state['order'] )->get_status();
		if ( 'card' === $case ) {
			$awaiting = WC()->session->get( 'order_awaiting_payment' ) === $state['order'];
		}
	}
} finally {
	foreach ( wc_get_orders( array( 'billing_email' => 'ada@example.com' ) ) as $order ) {
		$order->delete( true );
	}
	$product->delete( true );
	WC()->cart->empty_cart();
}

if ( $expected !== $codes ) {
	WP_CLI::error( 'express subscription: ' . wp_json_encode( $codes ) . ', expected ' . wp_json_encode( $expected ) );
}
if ( array( 'failed' ) !== array_values( array_unique( $statuses ) ) ) {
	WP_CLI::error( 'express subscription: an order without a payment is not failed: ' . wp_json_encode( $statuses ) );
}
if ( ! $awaiting ) {
	WP_CLI::error( 'express subscription: a retry would make a second order and a second subscription' );
}
WP_CLI::success( 'express subscription: only an order that can renew goes to the payment' );
