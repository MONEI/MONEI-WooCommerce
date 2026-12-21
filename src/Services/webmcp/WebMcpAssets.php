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
		// Inside the classic review table: `update_order_review` sends the table
		// again after each recalculation, so the data refreshes with it. Not on
		// `wp_enqueue_scripts`, which that AJAX request never runs.
		add_action( 'woocommerce_review_order_after_order_total', array( $this, 'print_checkout_data' ) );
	}

	/**
	 * Print what the classic adapter reports: the amounts the gateway charges and
	 * the flow of each available MONEI payment method, if any.
	 *
	 * @return void
	 */
	public function print_checkout_data() {
		// The same rule as the adapter script. With no available method the data
		// still shows the totals, with an empty payment method list.
		if ( ! self::is_enabled() || null === WC()->cart || ! $this->has_enabled_monei_gateway() ) {
			return;
		}

		$cart     = WC()->cart;
		$decimals = wc_get_price_decimals();
		$data     = array(
			'currency'       => get_woocommerce_currency(),
			// As the gateway: `monei_price_format` of the total.
			'amountTotal'    => monei_price_format( $cart->get_total( 'edit' ) ),
			// Gross, as the lines: lines plus shipping make the total. Each part is
			// rounded to the store decimals first, as the Store API does for Blocks.
			'amountShipping' => self::to_monei_amount( array( $cart->get_shipping_total(), $cart->get_shipping_tax() ), $decimals ),
			'amountTax'      => self::to_monei_amount( array( $cart->get_total_tax() ), $decimals ),
			'lineItems'      => array(),
			'paymentMethods' => $this->list_payment_methods(),
		);
		foreach ( $cart->get_cart() as $item ) {
			$data['lineItems'][] = array(
				'name'        => html_entity_decode( $item['data']->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'quantity'    => (int) $item['quantity'],
				'amountTotal' => self::to_monei_amount( array( $item['line_total'], $item['line_tax'] ), $decimals ),
			);
		}

		// JSON_HEX_TAG: a product name cannot close the element.
		printf(
			'<script type="application/json" id="monei-checkout-tools-data">%s</script>',
			wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with every < and & escaped.
		);
	}

	/**
	 * Sum amounts as the Store API shows them (each rounded to the store
	 * decimals), then convert the sum as the gateway does.
	 *
	 * @param array<int, float|string> $amounts  Amounts in major units.
	 * @param int                      $decimals Store price decimals.
	 *
	 * @return int
	 */
	private static function to_monei_amount( array $amounts, $decimals ) {
		$sum = 0.0;
		foreach ( $amounts as $amount ) {
			$sum += (float) wc_format_decimal( $amount, $decimals );
		}

		return monei_price_format( $sum );
	}

	/**
	 * The available MONEI payment methods, each with its gateway and flow.
	 *
	 * @return array<int, array{method: string, flow: string, gateway: string}>
	 */
	private function list_payment_methods() {
		$methods = array();
		foreach ( WC()->payment_gateways()->get_available_payment_gateways() as $id => $gateway ) {
			$is_redirect = 'yes' === $gateway->get_option( 'mode' );
			switch ( $id ) {
				case MONEI_GATEWAY_ID:
					$methods[] = array( 'card', $is_redirect ? 'redirect' : 'embedded', $id );
					break;
				case MONEI_GATEWAY_ID . '_bizum':
					$methods[] = array( 'bizum', $is_redirect ? 'redirect' : 'embedded', $id );
					break;
				case MONEI_GATEWAY_ID . '_paypal':
					$methods[] = array( 'paypal', $is_redirect ? 'redirect' : 'click', $id );
					break;
				case MONEI_GATEWAY_ID . '_mbway':
					$methods[] = array( 'mbway', 'redirect', $id );
					break;
				case MONEI_GATEWAY_ID . '_multibanco':
					$methods[] = array( 'multibanco', 'redirect', $id );
					break;
				case 'monei_apple_google':
					// One gateway, two payment methods; the first is the one reported as selected.
					$methods[] = array( 'applePay', 'click', $id );
					$methods[] = array( 'googlePay', 'click', $id );
					break;
			}
		}

		return array_map(
			fn( $entry ) => array(
				'method'  => $entry[0],
				'flow'    => $entry[1],
				'gateway' => $entry[2],
			),
			$methods
		);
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

		if ( ! $this->is_store_checkout_page() || ! $this->has_enabled_monei_gateway() ) {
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
	 * Whether the merchant turned on a MONEI gateway and saved a key.
	 *
	 * Not current availability: a country-limited method can become available
	 * when the buyer changes the billing country, and the adapters report
	 * availability as it changes.
	 *
	 * @return bool
	 */
	private function has_enabled_monei_gateway() {
		if ( '' === $this->api_key_service->get_api_key() || '' === $this->api_key_service->get_account_id() ) {
			return false;
		}
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( 0 === strpos( (string) $id, MONEI_GATEWAY_ID ) && 'yes' === $gateway->enabled ) {
				return true;
			}
		}

		return false;
	}
}
