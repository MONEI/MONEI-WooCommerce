<?php

namespace Monei\Services\agent;

use RuntimeException;
use wpdb;

class AgentLock {
	private wpdb $db;

	public function __construct( wpdb $db ) {
		$this->db = $db;
	}

	public function run( string $name, callable $work, int $wait = 4 ) {
		$key = hash( 'sha256', DB_NAME . ':' . $name );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks are connection-scoped.
		if ( '1' !== (string) $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s, %d)', $key, $wait ) ) ) {
			throw new RuntimeException( 'Cannot acquire the MONEI agent lock.' );
		}
		try {
			return $work();
		} finally {
			$this->db->get_var( $this->db->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
