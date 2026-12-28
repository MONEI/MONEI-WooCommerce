<?php

namespace Monei\Services;

use Monei\Repositories\PaymentMethodsRepository;

class PaymentMethodsService {

	public const GOOGLE_API = 'googlePay';
	public const APPLE_API  = 'applePay';
	public const PAYPAL_API = 'paypal';

	/**
	 * The MONEI payment method that each gateway needs. No gateway has the ID `monei_google`: the entry gives Google
	 * Pay a place in the map, because `monei_apple_google` needs Apple Pay.
	 */
	public const GATEWAY_METHODS = array(
		'monei'              => 'card',
		'monei_apple_google' => self::APPLE_API,
		'monei_google'       => self::GOOGLE_API,
		'monei_bizum'        => 'bizum',
		'monei_mbway'        => 'mbway',
		'monei_multibanco'   => 'multibanco',
		'monei_paypal'       => self::PAYPAL_API,
	);

	private PaymentMethodsRepository $repository;

	public function __construct( PaymentMethodsRepository $repository ) {
		$this->repository = $repository;
	}

	public function isGoogleEnabled(): bool {
		return $this->isListed( self::GOOGLE_API );
	}

	public function isAppleEnabled(): bool {
		return $this->isListed( self::APPLE_API );
	}

	public function isPaypalEnabled(): bool {
		return $this->isListed( self::PAYPAL_API );
	}

	/**
	 * Get available card brands from MONEI API metadata.
	 *
	 * @return array Array of lowercase brand names (e.g., ['visa', 'mastercard', 'amex']).
	 */
	public function getCardBrands(): array {
		$data = $this->repository->getPaymentMethods();

		// Extract card brands from metadata.card.brands
		if ( isset( $data['metadata']['card']['brands'] ) && is_array( $data['metadata']['card']['brands'] ) ) {
			return array_map( 'strtolower', array_values( array_filter( $data['metadata']['card']['brands'], 'is_string' ) ) );
		}

		// Fallback to common brands if API doesn't return any
		return array( 'visa', 'mastercard', 'amex', 'discover' );
	}

	/**
	 * Get availability of a specific payment method.
	 *
	 * @param string $methodId Gateway ID (e.g., 'monei_bizum', 'monei').
	 * @return array{countries: array|null}|null Null if the method is not enabled.
	 */
	public function getMethodAvailability( string $methodId ): ?array {
		$paymentData = $this->repository->getPaymentMethods();

		if ( ! self::isMethodOn( $methodId, $paymentData['paymentMethods'] ?? array() ) ) {
			return null;
		}

		return array( 'countries' => self::getCountries( $paymentData['metadata'][ self::GATEWAY_METHODS[ $methodId ] ] ?? array() ) );
	}

	/**
	 * Whether the MONEI gateways support the currency of the shop.
	 */
	public static function isCurrencySupported(): bool {
		return in_array( get_woocommerce_currency(), array( 'EUR', 'USD', 'GBP' ), true );
	}

	/**
	 * Whether a list of MONEI payment methods has the one that a gateway needs.
	 *
	 * @param string   $gateway_id      A key of GATEWAY_METHODS. Any other ID is never on.
	 * @param string[] $payment_methods
	 */
	public static function isMethodOn( string $gateway_id, array $payment_methods ): bool {
		return in_array( self::GATEWAY_METHODS[ $gateway_id ] ?? null, $payment_methods, true );
	}

	private function isListed( string $method ): bool {
		return in_array( $method, $this->repository->getPaymentMethods()['paymentMethods'] ?? array(), true );
	}

	/**
	 * @param mixed $metadata Metadata of one payment method.
	 */
	private static function getCountries( $metadata ): ?array {
		$countries = is_array( $metadata ) ? $metadata['countries'] ?? null : null;
		return is_array( $countries ) ? $countries : null;
	}
}
