<?php
/**
 * Contract test 23: each instrument has its own gateway switch. With the Bizum gateway off, a signed Bizum
 * agent.order answers `method_unavailable` and saves no order and no attempt, and a card agent.order passes the
 * gateway check. The card line names no product, so it stops at `out_of_stock` and sends no create to MONEI.
 * A second process sends the orders: WooCommerce builds its gateways once per process.
 *
 * Run: pnpm exec wp-env run tests-cli --env-cwd=wp-content/plugins/$(basename "$PWD") wp eval-file tests/wp-cli/agent-gateway-switch.php
 */

use Monei\Core\ContainerProvider;
use Monei\Services\agent\AgentOrder;
use Monei\Services\agent\AgentRegistration;
use Monei\Services\agent\AgentRoutes;

if ( 'dispatch' === ( $args[0] ?? null ) ) {
	global $wpdb;
	$container    = ContainerProvider::getContainer();
	$registration = $container->get( AgentRegistration::class );
	$mode         = $registration->mode();
	$secret       = $registration->signing_secret( $mode );
	$answers      = array();
	foreach (
		array(
			'bizum' => array( 'bizumPhone' => '+34600000000' ),
			'card'  => array( 'sessionId' => 'ucp_wpcli_gateway_switch' ),
		) as $name => $instrument
	) {
		$checkout  = 'ucs_wpcli_' . $name . '_' . bin2hex( random_bytes( 8 ) );
		$body      = (string) wp_json_encode(
			array(
				'type'            => 'agent.order',
				'mode'            => $mode,
				'agentShopId'     => $registration->state( $mode )['agentShopId'],
				'agentCheckoutId' => $checkout,
				'attempt'         => 1,
				'expectedTotal'   => 1000,
				'currency'        => 'EUR',
				'buyer'           => array(
					'name'  => 'Guest Buyer',
					'email' => 'guest@example.com',
				),
				'submitBefore'    => time() + 300,
				'lines'           => array(
					array(
						'id'       => '999999999',
						'quantity' => 1,
					),
				),
			) + $instrument
		);
		$time      = time();
		$signature = 't=' . $time . ',v2=' . hash_hmac( 'sha256', $time . '.' . $body, $secret );
		$response  = $container->get( AgentRoutes::class )->dispatch( 'agent.order', $body, $signature );
		$orders    = wc_get_orders(
			array(
				'meta_key'   => AgentOrder::CHECKOUT_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- A test lookup.
				'meta_value' => $checkout, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value -- A test lookup.
				'return'     => 'ids',
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin-owned attempt table.
		$attempts         = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}monei_agent_attempts WHERE checkout_id = %s", $checkout ) );
		$answers[ $name ] = array(
			'status'   => $response['status'],
			'body'     => wp_json_encode( $response['body'] ),
			'orders'   => count( $orders ),
			'attempts' => $attempts,
		);
	}
	echo wp_json_encode( $answers );
	return;
}

$options = array(
	'woocommerce_monei_settings'       => array( 'enabled' => 'yes' ),
	'woocommerce_monei_bizum_settings' => array( 'enabled' => 'no' ),
	'woocommerce_currency'             => 'EUR',
	'monei_apikey_mode'                => 'test',
	AgentRegistration::ENABLED_OPTION  => 'yes',
	'monei_agent_registration_test'    => array(
		'agentShopId'   => '00000000-0000-4000-8000-0000000000f1',
		'enabled'       => true,
		'signingSecret' => wp_generate_password( 32, false ),
	),
);
$saved   = array();
foreach ( $options as $name => $value ) {
	$saved[ $name ] = get_option( $name, null );
	update_option( $name, is_array( $value ) ? $value + (array) $saved[ $name ] : $value );
}

$fails = array();
try {
	// With exit_error, a failed child would halt this process before `finally` restores the options.
	$child    = WP_CLI::runcommand(
		'eval-file ' . escapeshellarg( __FILE__ ) . ' dispatch',
		array(
			'launch'     => true,
			'return'     => 'all',
			'exit_error' => false,
		)
	);
	$answers  = json_decode( $child->stdout, true );
	$expected = array(
		// Contract v1.2, "Example answers": `method_unavailable`, with no new order and no reservation.
		'bizum' => array(
			'status'   => 200,
			'body'     => '{"error":"create_failed","code":"method_unavailable","statusCode":"method_unavailable"}',
			'orders'   => 0,
			'attempts' => 0,
		),
		// Contract v1.2, "Example answers": `out_of_stock`, which comes after the gateway check.
		'card'  => array(
			'status'   => 200,
			'body'     => '{"error":"out_of_stock","message":"A requested item or quantity is unavailable."}',
			'orders'   => 0,
			'attempts' => 0,
		),
	);
	if ( 0 !== $child->return_code ) {
		$fails[] = 'the dispatch process failed: ' . trim( $child->stderr );
	}
	foreach ( $fails ? array() : $expected as $name => $answer ) {
		if ( ( $answers[ $name ] ?? null ) !== $answer ) {
			$fails[] = "$name answers " . wp_json_encode( $answers[ $name ] ?? null );
		}
	}
} finally {
	foreach ( $saved as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}
}

if ( $fails ) {
	WP_CLI::error( 'agent gateway switch: ' . implode( '; ', $fails ) );
}
WP_CLI::success( 'agent gateway switch: Bizum answers method_unavailable with no order; card passes the gateway check' );
