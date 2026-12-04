<?php

namespace Monei\Services\agent;

use RuntimeException;
use wpdb;

class AgentAttempts {
	private const SCHEMA_OPTION = 'monei_agent_attempt_schema';

	private wpdb $db;
	private string $table;

	public function __construct( wpdb $db ) {
		$this->db    = $db;
		$this->table = $db->prefix . 'monei_agent_attempts';
	}

	public function install(): void {
		if ( '1' === get_option( self::SCHEMA_OPTION ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $this->db->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$this->table} (
				checkout_id varchar(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				attempt bigint(20) unsigned NOT NULL,
				order_id bigint(20) unsigned NOT NULL,
				mode char(4) NOT NULL,
				amount bigint(20) unsigned NOT NULL,
				currency char(3) NOT NULL,
				state varchar(16) NOT NULL,
				started_at bigint(20) unsigned NOT NULL,
				result text NULL,
				PRIMARY KEY  (checkout_id,attempt)
			) $charset;"
		);
		if ( $this->db->last_error ) {
			throw new RuntimeException( 'Cannot install the MONEI agent attempt table.' );
		}
		update_option( self::SCHEMA_OPTION, '1', false );
	}

	/**
	 * Serialize preparation of the same WooCommerce order, including for different attempt numbers.
	 * The database reservation stays held after this lock is released and while the SDK request runs.
	 */
	public function with_lock( string $checkout, callable $work ) {
		$lock = hash( 'sha256', DB_NAME . ':' . $this->table . ':' . $checkout );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Locks and attempt state must be read from the database.
		if ( '1' !== (string) $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s, 4)', $lock ) ) ) {
			throw new RuntimeException( 'Cannot lock the MONEI agent order.' );
		}
		try {
			return $work();
		} finally {
			$this->db->get_var( $this->db->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public function find( string $checkout, int $attempt ): ?array {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table with the current site prefix.
		return $this->db->get_row( $this->db->prepare( "SELECT * FROM {$this->table} WHERE checkout_id = %s AND attempt = %d", $checkout, $attempt ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function latest( string $checkout, ?int $before = null ): ?array {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table with the current site prefix.
		$query = null === $before
			? $this->db->prepare( "SELECT * FROM {$this->table} WHERE checkout_id = %s ORDER BY attempt DESC LIMIT 1", $checkout )
			: $this->db->prepare( "SELECT * FROM {$this->table} WHERE checkout_id = %s AND attempt < %d ORDER BY attempt DESC LIMIT 1", $checkout, $before );
		return $this->db->get_row( $query, ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function reserve( string $checkout, int $attempt, array $values, bool $retry ): bool {
		$row = $values + array(
			'state'  => 'creating',
			'result' => null,
		);
		$key = array(
			'checkout_id' => $checkout,
			'attempt'     => $attempt,
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- Use atomic writes to the plugin-owned table.
		if ( $retry ) {
			return 1 === $this->db->update( $this->table, $row, $key + array( 'state' => 'blocked' ) );
		}
		return 1 === $this->db->query(
			$this->db->prepare(
				"INSERT IGNORE INTO {$this->table} (checkout_id, attempt, order_id, mode, amount, currency, state, started_at) VALUES (%s, %d, %d, %s, %d, %s, 'creating', %d)",
				$checkout,
				$attempt,
				$row['order_id'],
				$row['mode'],
				$row['amount'],
				$row['currency'],
				$row['started_at']
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	}

	public function finish( string $checkout, int $attempt, string $state, array $result, string $from = 'creating' ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Conditional update preserves a payment learned by IPN.
		$this->db->update(
			$this->table,
			array(
				'state'  => $state,
				'result' => wp_json_encode( $result ),
			),
			array(
				'checkout_id' => $checkout,
				'attempt'     => $attempt,
				'state'       => $from,
			)
		);
	}
}
