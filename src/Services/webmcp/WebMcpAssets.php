<?php
/**
 * WebMCP (browser agent tools) setting on the storefront.
 *
 * @package Monei
 */

namespace Monei\Services\webmcp;

use Monei\Services\ApiKeyService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies the "WebMCP for browser agents" setting to every page that loads monei.js.
 *
 * Off: monei.js gets `disableWebMCP()` right after it loads, before any MONEI
 * component renders, so no frame exposes tools and no origin-trial token lands on
 * the page. On: the checkout page loads monei.js and the checkout tools adapter,
 * also when every MONEI method is a redirect and nothing else would load monei.js.
 *
 * The contract is `docs/checkout-tools-contract.md` in MONEI/monei-js.
 */
class WebMcpAssets {

	/**
	 * Option of the setting. 'yes' or 'no'; absent means on.
	 */
	const OPTION = 'monei_webmcp_enabled';

	/**
	 * Handle of the checkout tools adapter.
	 */
	const SCRIPT_HANDLE = 'monei-checkout-tools';

	/**
	 * API key service, for the MONEI test mode.
	 *
	 * @var ApiKeyService
	 */
	private $api_key_service;

	/**
	 * @param ApiKeyService $api_key_service API key service.
	 */
	public function __construct( ApiKeyService $api_key_service ) {
		$this->api_key_service = $api_key_service;
	}

	/**
	 * Register the frontend hooks.
	 *
	 * @return void
	 */
	public function init() {
		// Before the gateway and express handlers (priority 10), so they reuse this
		// registration of `monei` and the inline script stays on it.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 5 );
	}

	/**
	 * Off: attach the disable to `monei`. On: load the adapter on the checkout page.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->is_monei_js_page() ) {
			return;
		}

		if ( ! wp_script_is( 'monei', 'registered' ) ) {
			wp_register_script( 'monei', 'https://js.monei.com/v3/monei.js', '', '3.0', true );
		}

		if ( ! self::is_enabled() ) {
			wp_add_inline_script( 'monei', 'window.monei && window.monei.disableWebMCP && window.monei.disableWebMCP();', 'after' );
			return;
		}

		if ( ! $this->is_store_checkout_page() || ! $this->has_available_monei_gateway() ) {
			return;
		}

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			plugins_url( 'public/js/monei-checkout-tools.min.js', MONEI_MAIN_FILE ),
			array( 'monei' ),
			MONEI_VERSION,
			true
		);
		// JSON, not wp_localize_script: that turns false into "". Every MONEI gateway
		// charges in the one mode of the API key, so one flag serves every method.
		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'window.moneiCheckoutTools = ' . wp_json_encode( array( 'testMode' => $this->api_key_service->is_test_mode() ) ) . ';',
			'before'
		);
	}

	/**
	 * Whether the merchant left the setting on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return 'no' !== get_option( self::OPTION, 'yes' );
	}

	/**
	 * Pages where a MONEI gateway or express button can load monei.js.
	 *
	 * `is_checkout()` also covers order-pay and order-received.
	 *
	 * @return bool
	 */
	private function is_monei_js_page() {
		return is_checkout() || is_add_payment_method_page() || is_product() || is_cart();
	}

	/**
	 * The store checkout itself, not order-pay or order-received.
	 *
	 * @return bool
	 */
	private function is_store_checkout_page() {
		return is_checkout() && ! is_checkout_pay_page() && ! is_order_received_page();
	}

	/**
	 * Whether the buyer can pay with at least one MONEI gateway here.
	 *
	 * @return bool
	 */
	private function has_available_monei_gateway() {
		foreach ( array_keys( WC()->payment_gateways()->get_available_payment_gateways() ) as $id ) {
			if ( 0 === strpos( (string) $id, MONEI_GATEWAY_ID ) ) {
				return true;
			}
		}

		return false;
	}
}
