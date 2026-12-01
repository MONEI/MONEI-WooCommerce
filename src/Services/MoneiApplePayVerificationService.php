<?php

namespace Monei\Services;

use Monei\Services\payment\MoneiPaymentServices;
use Monei\ApiException;
use Monei\MoneiClient;
use WC_Admin_Settings;
use WC_Monei_Logger;
use RuntimeException;

/**
 * Class to verify Apple Pay Registration.
 * Expose apple-developer-merchantid-domain-association at https://example.com/.well-known/apple-developer-merchantid-domain-association.
 *
 * @since 5.5
 */
class MoneiApplePayVerificationService {

	const DOMAIN_ASSOCIATION_FILE_NAME = 'apple-developer-merchantid-domain-association';
	const DOMAIN_ASSOCIATION_DIR       = '.well-known';

	private MoneiPaymentServices $moneiPaymentServices;

	public function __construct( MoneiPaymentServices $moneiPaymentServices ) {
		$this->moneiPaymentServices = $moneiPaymentServices;
		add_action( 'parse_request', array( $this, 'expose_on_domain_association_request' ), 1 );
		add_action( 'woocommerce_update_options_payment_gateways_monei_apple_google', array( $this, 'apple_domain_register' ) );
	}

	/**
	 * Apple API Domain registration.
	 * Automatically registers domain with Apple Pay when gateway is enabled.
	 */
	public function apple_domain_register() {
		if ( ! check_admin_referer( 'woocommerce-settings' ) ) {
			return;
		}

		// Check if Apple/Google Pay is enabled
		if ( ! isset( $_POST['woocommerce_monei_apple_google_enabled'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$enabled_value = wc_clean( wp_unslash( $_POST['woocommerce_monei_apple_google_enabled'] ) );

		if ( 'yes' !== $enabled_value && '1' !== $enabled_value ) {
			return;
		}

		try {
			// Extract domain from site URL (WordPress best practice)
			$parsed_url = wp_parse_url( home_url() );
			$domain     = isset( $parsed_url['host'] ) ? $parsed_url['host'] : '';

			// Ensure domain is not empty before registering
			if ( empty( $domain ) ) {
				WC_Monei_Logger::logError( 'Apple Pay domain registration failed: empty domain' );
				WC_Admin_Settings::add_error( __( 'Apple Pay domain registration failed: unable to determine domain.', 'monei' ) );
				return;
			}

			$this->moneiPaymentServices->register_apple_domain( $domain );

			WC_Monei_Logger::logDebug( 'Apple Pay domain registered successfully: ' . $domain );
			WC_Admin_Settings::add_message( __( 'Apple Pay domain registered successfully.', 'monei' ) );
		} catch ( ApiException $e ) {
			WC_Monei_Logger::logError( 'Apple Pay domain registration failed for ' . $domain . ': ' . $e->getMessage() );
			$response_body = json_decode( $e->getResponseBody() );
			if ( $response_body && isset( $response_body->message ) ) {
				WC_Admin_Settings::add_error( __( 'Apple Pay', 'monei' ) . ': ' . $response_body->message );
			} else {
				WC_Admin_Settings::add_error( __( 'Apple Pay domain registration failed. Please check the logs.', 'monei' ) );
			}
		}
	}

	/**
	 * Register the shop domain with the client of a key, outside the settings save.
	 *
	 * @throws ApiException|\RuntimeException When MONEI refuses it or the domain is empty.
	 */
	public static function register_domain( MoneiClient $client ): void {
		$domain = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( empty( $domain ) ) {
			throw new RuntimeException( 'empty domain' );
		}
		$client->applePayDomain->register( array( 'domainName' => $domain ) );
	}

	/**
	 * Expose DOMAIN_ASSOCIATION_FILE_NAME on https://example.com/.well-known/apple-developer-merchantid-domain-association request.
	 *
	 * @param $wp
	 */
	public function expose_on_domain_association_request( $wp ) {
		if ( isset( $wp->request ) && ( self::DOMAIN_ASSOCIATION_DIR . '/' . self::DOMAIN_ASSOCIATION_FILE_NAME ) === $wp->request ) {
			$file_path = WC_Monei()->plugin_path() . '/' . self::DOMAIN_ASSOCIATION_FILE_NAME;

			if ( file_exists( $file_path ) ) {
				header( 'Content-Type: text/plain' );
				header( 'Content-Disposition: inline; filename="' . self::DOMAIN_ASSOCIATION_FILE_NAME . '"' );
				echo esc_html( file_get_contents( $file_path ) );
			} else {
				status_header( 404 );
				echo 'Apple Pay domain verification file not found';
			}
			exit;
		}
	}
}
