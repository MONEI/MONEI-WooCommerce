<?php
/**
 * Contract test 7: the installed attempt table lets only one request reserve an attempt.
 * It drops the table first, so run it in the wp-env tests environment only, never `cli`:
 * the dev environment serves the tunnel shop, and the drop deletes its open attempts.
 *
 * Run: pnpm exec wp-env run tests-cli --env-cwd=wp-content/plugins/$(basename "$PWD") wp eval-file tests/wp-cli/agent-attempts-unique.php
 */

use Monei\Core\ContainerProvider;
use Monei\Services\agent\AgentAttempts;

global $wpdb;

$table = $wpdb->prefix . 'monei_agent_attempts';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Test-only reset of the plugin-owned table.
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
delete_option( 'monei_agent_attempt_schema' );

$attempts = ContainerProvider::getContainer()->get( AgentAttempts::class );
$attempts->install();

$checkout = 'ucs_' . bin2hex( random_bytes( 16 ) );
$values   = array(
	'mode'       => 'test',
	'amount'     => 1000,
	'currency'   => 'EUR',
	'started_at' => time(),
);

$fails = array();
if ( true !== $attempts->reserve( $checkout, 1, array( 'order_id' => 101 ) + $values, false ) ) {
	$fails[] = 'the first reservation failed';
}
if ( false !== $attempts->reserve( $checkout, 1, array( 'order_id' => 202 ) + $values, false ) ) {
	$fails[] = 'a second reservation of the same attempt succeeded';
}
$winner = $attempts->find( $checkout, 1 );
if ( 101 !== (int) ( $winner['order_id'] ?? 0 ) ) {
	$fails[] = 'the reservation holds order ' . ( $winner['order_id'] ?? 'none' );
}

if ( $fails ) {
	WP_CLI::error( 'agent attempts: ' . implode( '; ', $fails ) );
}
WP_CLI::success( 'agent attempts: the table refuses a second reservation of one attempt' );
