<?php

namespace Monei\Services\agent;

use RuntimeException;
use WC_Monei_Logger;

class AgentRoutes {
	public const QUOTE = 'monei_agent_quote';
	public const ORDER = 'monei_agent_order';
	public const FEED  = 'monei_agent_feed';
	// Contract "Product feed": the path ends with `.jsonl.gz`, or OpenAI Business Hub refuses the URL.
	private const FEED_FILE = 'monei-agent-feed.jsonl.gz';

	private AgentRegistration $registration;
	private AgentSignature $signature;
	private AgentCatalog $catalog;
	private AgentOrder $orders;
	private AgentFeed $feed;

	public function __construct( AgentRegistration $registration, AgentSignature $signature, AgentCatalog $catalog, AgentOrder $orders, AgentFeed $feed ) {
		$this->registration = $registration;
		$this->signature    = $signature;
		$this->catalog      = $catalog;
		$this->orders       = $orders;
		$this->feed         = $feed;
	}

	public function init(): void {
		add_action( 'woocommerce_api_' . self::QUOTE, fn() => $this->signed_route( 'agent.quote' ) );
		add_action( 'woocommerce_api_' . self::ORDER, fn() => $this->signed_route( 'agent.order' ) );
		add_action( 'woocommerce_api_' . self::FEED, array( $this, 'feed' ) );
		add_action( 'parse_request', array( $this, 'feed_on_path' ), 0 );
		add_action( AgentRegistration::RETRY_HOOK, array( $this->registration, 'retry' ) );
		add_action( 'admin_init', array( $this->registration, 'retry_on_admin_load' ) );
	}

	private function signed_route( string $type ): void {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			header( 'Allow: POST' );
			wp_send_json( array( 'error' => 'method' ), 405 );
		}
		$body = file_get_contents( 'php://input', false, null, 0, 262145 );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate the original signature header.
		$signature = isset( $_SERVER['HTTP_MONEI_SIGNATURE'] ) ? wp_unslash( $_SERVER['HTTP_MONEI_SIGNATURE'] ) : '';
		$response  = $this->dispatch( $type, (string) $body, $signature );
		wp_send_json( $response['body'], $response['status'] );
	}

	public function dispatch( string $type, string $body, string $signature ): array {
		$data = strlen( $body ) <= 262144 ? $this->signature->verify( $body, $signature, $type ) : null;
		if ( ! $data ) {
			return array(
				'status' => 401,
				'body'   => array( 'error' => 'signature' ),
			);
		}
		if ( ! self::valid_input( $data ) ) {
			return array(
				'status' => 400,
				'body'   => array( 'error' => 'request' ),
			);
		}
		$mode    = $this->registration->mode();
		$enabled = $this->registration->is_registered( $mode );
		if ( 'agent.quote' === $type && ( ! $enabled || $mode !== $data['mode'] ) ) {
			return array(
				'status' => 404,
				'body'   => array( 'error' => 'mode' ),
			);
		}
		try {
			$answer = 'agent.order' === $type
				? $this->orders->submit( $data, $mode, $enabled )
				: $this->catalog->calculate( $data )['quote'];
		} catch ( RuntimeException $e ) {
			return array(
				'status' => 503,
				'body'   => array( 'error' => 'unavailable' ),
			);
		}
		return array(
			'status' => 200,
			'body'   => $answer,
		);
	}

	/**
	 * Plain permalinks have no rewrite to the bare path, so the settings link shows the `index.php` fallback.
	 */
	public static function feed_url(): string {
		global $wp_rewrite;
		$pretty = $wp_rewrite->using_permalinks() && ! $wp_rewrite->using_index_permalinks();
		return home_url( '/' . ( $pretty ? '' : 'index.php/' ) . self::FEED_FILE );
	}

	private static function is_feed_path( string $request_uri, string $home_url ): bool {
		$home = rtrim( (string) wp_parse_url( $home_url, PHP_URL_PATH ), '/' );
		$path = explode( '?', $request_uri, 2 )[0];
		return in_array( $path, array( $home . '/' . self::FEED_FILE, $home . '/index.php/' . self::FEED_FILE ), true );
	}

	public function feed_on_path(): void {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared exactly with two fixed paths, never output.
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		if ( is_string( $request_uri ) && self::is_feed_path( $request_uri, home_url() ) ) {
			$this->feed();
		}
	}

	public function feed(): void {
		// The removal loop below stops at the topmost buffer it cannot remove, so any such buffer stays.
		$unremovable = self::find_unremovable_buffer( ob_get_status( true ) );
		if ( null !== $unremovable ) {
			WC_Monei_Logger::logError( sprintf( 'MONEI agent feed: the output buffer "%s" cannot be removed, so the feed answers 503.', $unremovable ) );
		}
		$response = $this->feed_response( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ), $unremovable );
		// phpcs:ignore WordPress.PHP.IniSet.Risky -- A compressed stream would gzip the gzip file again.
		ini_set( 'zlib.output_compression', '0' );
		// The `wc-api` alias runs inside a WooCommerce output buffer.
		// ob_end_clean() on a buffer started without the removable flag sends a notice into the body, so stop there.
		while ( ob_get_level() > 0 && ( ob_get_status()['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE ) ) {
			ob_end_clean();
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		header_remove( 'Content-Encoding' );
		// The alias got nocache_headers(), which a 200 must not keep beside its public Cache-Control.
		header_remove( 'Expires' );
		header_remove( 'Pragma' );
		status_header( $response['status'] );
		foreach ( $response['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The gzip bytes or a JSON-encoded error.
		echo $response['body'];
		exit;
	}

	/**
	 * @param string|null $unremovable_buffer The handler name of an output buffer the answer must pass through.
	 * @return array{status: int, headers: array<string, string>, body: string} HEAD gets the GET headers and no body.
	 */
	public function feed_response( string $method, ?string $unremovable_buffer = null ): array {
		$response = 'GET' === $method || 'HEAD' === $method
			? $this->feed_get()
			: self::feed_refusal( 405, 'method', array( 'Allow' => 'GET, HEAD' ) );
		if ( null !== $unremovable_buffer ) {
			// The buffer can change the bytes: the gzip file could reach the client compressed again or cut by its byte count.
			if ( 200 === $response['status'] ) {
				$response = self::feed_refusal( 503, 'unavailable', array( 'Retry-After' => '3600' ) );
			}
			unset( $response['headers']['Content-Length'] );
		}
		if ( 'HEAD' === $method ) {
			$response['body'] = '';
		}
		return $response;
	}

	private function feed_get(): array {
		$body = $this->feed_body();
		if ( null === $body ) {
			return $this->registration->is_registered( $this->registration->mode() )
				? self::feed_refusal( 503, 'unavailable', array( 'Retry-After' => '1' ) )
				: self::feed_refusal( 404, 'not_found' );
		}
		$gzip = gzencode( $body );
		if ( false === $gzip ) {
			return self::feed_refusal( 503, 'unavailable', array( 'Retry-After' => '1' ) );
		}
		return array(
			'status'  => 200,
			'headers' => array(
				'Content-Type'   => 'application/gzip',
				'Content-Length' => (string) strlen( $gzip ),
				'Cache-Control'  => 'public, max-age=60',
			),
			'body'    => $gzip,
		);
	}

	private static function feed_refusal( int $status, string $error, array $headers = array() ): array {
		$body = (string) wp_json_encode( array( 'error' => $error ) );
		return array(
			'status'  => $status,
			'headers' => $headers + array(
				'Content-Type'   => 'application/json; charset=UTF-8',
				'Content-Length' => (string) strlen( $body ),
				'Cache-Control'  => 'no-store',
			),
			'body'    => $body,
		);
	}

	/**
	 * @param array<int, array{name?: string, flags?: int}> $levels ob_get_status( true ), outermost first.
	 * @return string|null The handler name of the topmost buffer that cannot be removed.
	 */
	public static function find_unremovable_buffer( array $levels ): ?string {
		foreach ( array_reverse( $levels ) as $level ) {
			if ( ! ( ( $level['flags'] ?? 0 ) & PHP_OUTPUT_HANDLER_REMOVABLE ) ) {
				return (string) ( $level['name'] ?? '' );
			}
		}
		return null;
	}

	public function feed_body(): ?string {
		return $this->registration->is_registered( $this->registration->mode() ) ? $this->feed->body() : null;
	}

	private static function valid_input( array $data ): bool {
		if ( ! self::valid_checkout_id( $data['agentCheckoutId'] ?? null )
			|| ! is_string( $data['currency'] ?? null ) || ! preg_match( '/^[A-Z]{3}\z/', $data['currency'] )
			|| ! is_array( $data['lines'] ?? null ) || ! $data['lines']
			|| ( isset( $data['selectedShipping'] ) && ! is_string( $data['selectedShipping'] ) ) ) {
			return false;
		}
		foreach ( $data['lines'] as $line ) {
			$id = $line['id'] ?? null;
			if ( ( ! is_string( $id ) && ! is_int( $id ) ) || ! is_int( $line['quantity'] ?? null ) || $line['quantity'] < 1 ) {
				return false;
			}
		}
		foreach ( array( 'shippingAddress', 'billingAddress' ) as $field ) {
			if ( isset( $data[ $field ] ) && ( ! is_array( $data[ $field ] ) || array_filter( $data[ $field ], fn( $value ) => ! is_string( $value ) ) ) ) {
				return false;
			}
		}
		if ( 'agent.quote' === $data['type'] ) {
			return true;
		}

		$buyer = $data['buyer'] ?? array();
		$card  = is_string( $data['sessionId'] ?? null ) && 0 === strpos( $data['sessionId'], 'ucp_' );
		$bizum = is_string( $data['bizumPhone'] ?? null ) && '' !== $data['bizumPhone'];
		return is_int( $data['attempt'] ?? null ) && $data['attempt'] > 0
			&& is_int( $data['submitBefore'] ?? null )
			&& is_int( $data['expectedTotal'] ?? null ) && $data['expectedTotal'] >= 0
			&& $card !== $bizum
			&& ( ! isset( $data['sessionId'] ) || $card )
			&& ( ! isset( $data['bizumPhone'] ) || $bizum )
			&& is_string( $buyer['name'] ?? null ) && '' !== trim( $buyer['name'] )
			&& is_string( $buyer['email'] ?? null ) && is_email( $buyer['email'] )
			&& ( ! isset( $buyer['phone'] ) || is_string( $buyer['phone'] ) );
	}

	public static function valid_checkout_id( $value ): bool {
		return is_string( $value ) && (bool) preg_match( '/^ucs_[A-Za-z0-9_-]{1,124}\z/', $value );
	}
}
