<?php

namespace Monei\Services\agent;

use RuntimeException;

class AgentRoutes {
	public const QUOTE = 'monei_agent_quote';
	public const ORDER = 'monei_agent_order';
	public const FEED  = 'monei_agent_feed';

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

	public static function feed_url(): string {
		return home_url( '/?wc-api=' . self::FEED );
	}

	public function feed(): void {
		if ( 'GET' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			header( 'Allow: GET' );
			wp_send_json( array( 'error' => 'method' ), 405 );
		}
		$body = $this->feed_body();
		if ( null === $body ) {
			if ( ! $this->registration->is_registered( $this->registration->mode() ) ) {
				wp_send_json( array( 'error' => 'not_found' ), 404 );
			}
			header( 'Retry-After: 1' );
			wp_send_json( array( 'error' => 'unavailable' ), 503 );
		}
		header( 'Content-Type: application/x-ndjson; charset=UTF-8' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The feed body is already JSON-encoded.
		echo $body;
		exit;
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
