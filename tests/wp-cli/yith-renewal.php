<?php
/**
 * One YITH renewal makes one charge attempt, also in a request that loads the front end files and the gateways.
 * MONEI refuses a second charge of a paid order, and the plugin would then set that paid order to failed.
 *
 * YITH is not installed here: the check defines the one YITH function that the renewal calls. A closed proxy port
 * stops each call to MONEI, so every attempt ends in the error action that the check counts.
 *
 * Run: pnpm exec wp-env run tests-cli --env-cwd=wp-content/plugins/$(basename "$PWD") wp eval-file tests/wp-cli/yith-renewal.php
 */

if ( function_exists( 'ywsbs_get_subscription' ) ) {
	WP_CLI::error( 'yith renewal: turn YITH WooCommerce Subscription off for this check' );
} else {
	function ywsbs_get_subscription( $id ) {
		return new class() {
			public function get( $key ) {
				return '_monei_sequence_id' === $key ? 'yith_renewal_sequence' : null;
			}
		};
	}
}

// The HTTP client of the SDK reads $_SERVER before getenv(). A proxy exception of the container must not open the way.
foreach ( array( 'NO_PROXY', 'no_proxy' ) as $name ) {
	putenv( $name );
	unset( $_SERVER[ $name ] );
}
$_SERVER['HTTPS_PROXY'] = 'http://127.0.0.1:9';
putenv( 'HTTPS_PROXY=http://127.0.0.1:9' );
add_filter( 'pre_wp_mail', '__return_true' );

if ( ! class_exists( 'WC_Monei_Addons_Redirect_Hooks' ) ) {
	WP_CLI::error( 'yith renewal: the front end files are not loaded, so the check proves nothing' );
}
WC()->payment_gateways()->payment_gateways();

$attempts = array();
add_action(
	'wc_gateway_monei_scheduled_subscription_payment_error',
	function ( $error ) use ( &$attempts ) {
		$attempts[] = $error->getMessage();
	}
);

$order = wc_create_order();
if ( ! $order instanceof WC_Order ) {
	WP_CLI::error( 'yith renewal: cannot create the order' );
}
try {
	$order->set_payment_method( 'monei' );
	$order->set_total( 10 );
	$order->update_meta_data( 'is_a_renew', 'yes' );
	$order->update_meta_data( 'subscriptions', array( 1 ) );
	$order->save();
	do_action( 'ywsbs_pay_renew_order_with_monei', $order );
} finally {
	$order->delete( true );
}

if ( 1 !== count( $attempts ) ) {
	WP_CLI::error( 'yith renewal: ' . count( $attempts ) . ' charge attempts for one renewal, expected 1' );
}
if ( false === strpos( $attempts[0], '127.0.0.1' ) ) {
	WP_CLI::error( 'yith renewal: the attempt did not stop at the closed proxy: ' . $attempts[0] );
}
WP_CLI::success( 'yith renewal: one charge attempt for one renewal' );
