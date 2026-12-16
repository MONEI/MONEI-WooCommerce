<?php
/**
 * Contract test 23: each instrument has its own gateway switch. With the Bizum gateway off, the card gateway
 * still reads on. AgentOrder reads `enabled` of WooCommerce's own gateway list, so this checks that list.
 * A second process reads the list: WooCommerce builds its gateways once per process.
 *
 * Run: pnpm exec wp-env run tests-cli --env-cwd=wp-content/plugins/$(basename "$PWD") wp eval-file tests/wp-cli/agent-gateway-switch.php
 */

$options = array(
	'woocommerce_monei_settings'       => 'yes',
	'woocommerce_monei_bizum_settings' => 'no',
);
$saved   = array();
foreach ( $options as $name => $enabled ) {
	$saved[ $name ] = get_option( $name, null );
	update_option( $name, array( 'enabled' => $enabled ) + (array) $saved[ $name ] );
}

try {
	$read     = 'echo wp_json_encode( array_map( fn( $gateway ) => $gateway->enabled, array_intersect_key( WC()->payment_gateways()->payment_gateways(), array_flip( array( "monei", "monei_bizum" ) ) ) ) );';
	$enabled  = json_decode(
		(string) WP_CLI::runcommand(
			'eval ' . escapeshellarg( $read ),
			array(
				'launch' => true,
				'return' => true,
			)
		),
		true
	);
	$expected = array(
		'monei'       => 'yes',
		'monei_bizum' => 'no',
	);
	$fails    = array();
	foreach ( $expected as $id => $value ) {
		if ( ! isset( $enabled[ $id ] ) ) {
			$fails[] = "gateway $id is missing";
		} elseif ( $value !== $enabled[ $id ] ) {
			$fails[] = "gateway $id reads " . $enabled[ $id ];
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
WP_CLI::success( 'agent gateway switch: Bizum reads off and card reads on' );
