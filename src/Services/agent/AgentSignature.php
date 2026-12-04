<?php

namespace Monei\Services\agent;

use Monei\ApiException;
use Monei\Configuration;
use Monei\MoneiClient;

class AgentSignature {
	private AgentRegistration $registration;
	/** @var callable(): int */
	private $clock;

	public function __construct( AgentRegistration $registration, callable $clock ) {
		$this->registration = $registration;
		$this->clock        = $clock;
	}

	public function verify( string $body, string $signature, string $type ): ?array {
		$data = json_decode( $body, true );
		$mode = $data['mode'] ?? null;
		if ( ! in_array( $mode, array( 'test', 'live' ), true ) || ( $data['type'] ?? null ) !== $type ) {
			return null;
		}

		$shop   = $this->registration->state( $mode );
		$secret = $this->registration->signing_secret( $mode );
		if ( '' === $secret || ! isset( $shop['agentShopId'] ) || $shop['agentShopId'] !== ( $data['agentShopId'] ?? null ) ) {
			return null;
		}
		if ( 1 !== preg_match_all( '/(?:^|,)t=([^,]*)/', $signature, $matches ) || ! preg_match( '/^[1-9][0-9]{0,10}\z/', $matches[1][0] ) ) {
			return null;
		}
		if ( abs( ( $this->clock )() - (int) $matches[1][0] ) > 300 ) {
			return null;
		}
		try {
			( new MoneiClient( '', new Configuration() ) )->verifySignature( $body, $signature, $secret );
		} catch ( ApiException $e ) {
			return null;
		}
		return $data;
	}
}
