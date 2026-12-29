<?php

namespace Monei\Gateways\Abstracts;

use Monei\Core\ContainerProvider;
use Monei\Features\Subscriptions\SubscriptionHandlerInterface;
use Monei\Model\PaymentStatus;
use Monei\Repositories\PaymentMethodsRepository;
use Monei\Services\payment\MoneiPaymentServices;
use Monei\Services\payment\PaymentTokenGuard;
use Monei\Services\ApiKeyService;
use Monei\Services\CustomerService;
use Monei\Services\MoneiStatusCodeHandler;
use Monei\Services\PaymentMethodsService;
use Monei\Settings\PaymentMethodNotices;
use Monei\Templates\TemplateManager;
use Exception;
use Throwable;
use WC_Admin_Settings;
use WC_Blocks_Utils;
use WC_Monei_Logger;
use WC_Order;
use WC_Payment_Gateway;
use WC_Payment_Tokens;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstract class that will be inherited by all payment methods.
 *
 * @since 5.0
 */
abstract class WCMoneiPaymentGateway extends WC_Payment_Gateway {

	const SALE_TRANSACTION_TYPE     = 'SALE';
	const PRE_AUTH_TRANSACTION_TYPE = 'AUTH';
	const VERIFY_TRANSACTION_TYPE   = 'VERIF';

	/**
	 * Is sandbox?
	 *
	 * @var bool
	 */
	public $testmode;

	/**
	 * Is debug active?
	 *
	 * @var bool
	 */
	public $debug;

	/**
	 * What to do after payment?. processing or completed.
	 *
	 * @var string
	 */
	public $status_after_payment;

	/**
	 * Hide Logo in checkout.
	 *
	 * @var bool
	 */
	public $hide_logo;

	/**
	 * Account ID.
	 *
	 * @var string
	 */
	public $account_id;

	/**
	 * API Key.
	 *
	 * @var string
	 */
	public $api_key;

	/**
	 * Shop Name.
	 *
	 * @var string
	 */
	public $shop_name;

	/**
	 * Subscription plugin in use, or null when no subscription plugin is active.
	 *
	 * Declared here because WCMoneiPaymentGatewayComponent::process_payment() reads it
	 * on every gateway it serves, not only on the ones that set it.
	 *
	 * @var SubscriptionHandlerInterface|null
	 */
	protected ?SubscriptionHandlerInterface $handler = null;

	/**
	 * Password.
	 *
	 * @var string
	 */
	public $password;

	/**
	 * Enable Tokenization.
	 *
	 * @var bool
	 */
	public $tokenization;

	/**
	 * Enable Pre-Auth.
	 *
	 * @var bool
	 */
	public $pre_auth;

	/**
	 * Enable Debugging.
	 *
	 * @var bool
	 */
	public $logging;

	/** @var string */
	public $notify_url;

	/**
	 * Form option fields.
	 *
	 * @var array
	 */
	public $form_fields = array();

	public PaymentMethodsService $paymentMethodsService;
	private TemplateManager $templateManager;
	private ApiKeyService $apiKeyService;
	protected MoneiPaymentServices $moneiPaymentServices;
	/** @var MoneiStatusCodeHandler */
	protected $statusCodeHandler;

	public function __construct(
		PaymentMethodsService $paymentMethodsService,
		TemplateManager $templateManager,
		ApiKeyService $apiKeyService,
		MoneiPaymentServices $moneiPaymentServices,
		MoneiStatusCodeHandler $statusCodeHandler
	) {
		$this->paymentMethodsService = $paymentMethodsService;
		$this->templateManager       = $templateManager;
		$this->apiKeyService         = $apiKeyService;
		$this->moneiPaymentServices  = $moneiPaymentServices;
		$this->statusCodeHandler     = $statusCodeHandler;
	}

	/**
	 * Whether the checkout can offer this gateway: the shop has a key and an account ID, the
	 * method is on in MONEI and MONEI supports the currency of the shop.
	 *
	 * Reads the stored payment methods, and calls MONEI when they are due. Keep it out of
	 * gateway constructors: pages without a checkout also build the gateways.
	 *
	 * @access public
	 * @return bool
	 */
	protected function is_valid_for_use() {
		if ( ! $this->apiKeyService->has_credentials() ) {
			return false;
		}

		return $this->paymentMethodsService->getMethodAvailability( $this->id ) && PaymentMethodsService::isCurrencySupported();
	}

	public function is_available() {
		$isEnabled = $this->enabled === 'yes' && $this->is_valid_for_use();
		if ( ! $isEnabled ) {
			return false;
		}
		$billingCountry = WC()->customer !== null && ! empty( WC()->customer->get_billing_country() )
			? WC()->customer->get_billing_country()
			: wc_get_base_location()['country'];

		$methodAvailability = $this->paymentMethodsService->getMethodAvailability( $this->id );

		return ( empty( $methodAvailability['countries'] ) || in_array( $billingCountry, $methodAvailability['countries'], true ) );
	}

	/**
	 * Override the get_icon method to add a custom class to the icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		$output = $this->icon ?: '';
		return apply_filters( 'woocommerce_gateway_icon', $output, $this->id );
	}

	/**
	 * Admin Panel Options
	 *
	 * @access public
	 * @since 5.0
	 * @return void
	 */
	public function admin_options() {
		if ( ! $this->apiKeyService->has_credentials() ) {
			$this->render_notice( 'notice-admin-gateway-not-available-api' );
			return;
		}
		if ( ! PaymentMethodsService::isCurrencySupported() ) {
			$this->render_notice( 'notice-admin-gateway-not-available' );
			return;
		}
		$container = ContainerProvider::getContainer();
		$answer    = $container->get( PaymentMethodsRepository::class )->refresh();
		$text      = $container->get( PaymentMethodNotices::class )->getText( $answer, array( $this->id ) );
		if ( '' !== $text ) {
			$this->render_notice(
				'notice-admin-gateway-not-enabled-monei',
				array(
					'text'               => $text,
					'type'               => PaymentMethodNotices::getNoticeType( $answer ),
					// In an outage the MONEI Dashboard does not help: the text names the MONEI settings.
					'has_dashboard_link' => PaymentMethodsRepository::NO_ANSWER !== $answer['result'],
				)
			);
		}
		parent::admin_options();
	}

	private function render_notice( string $template_name, array $data = array() ): void {
		$template = $this->templateManager->getTemplate( $template_name );
		if ( $template ) {
			$template->render( $data );
		}
	}

	/**
	 * @param int    $order_id
	 * @param null   $amount
	 * @param string $reason
	 *
	 * @return bool
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		if ( null === $amount ) {
			$amount = $order->get_total();
		}

		$payment_id = $order->get_meta( '_payment_order_number_monei', true );

		try {
			$result = $this->moneiPaymentServices->refund_payment( $payment_id, monei_price_format( $amount ) );

			// SDK PHPDoc is misleading - getStatus() returns string, not PaymentStatus object
			// @phpstan-ignore-next-line
			if ( PaymentStatus::REFUNDED === $result->getStatus() || PaymentStatus::PARTIALLY_REFUNDED === $result->getStatus() ) {
				$this->log( $amount . ' Refund approved.', 'debug' );

				$order->add_order_note( __( 'MONEI Refund Approved:', 'monei' ) . wc_price( $amount ) . '<br/>Status: ' . $result->getStatus() . ' ' . $result->getStatusMessage() );

				return true;
			}
			// MONEI accepted the call, so the money can be on its way. A second refund would send it again.
			$order->add_order_note(
				sprintf(
					/* translators: %s: MONEI payment status. */
					__( 'MONEI answered the refund with the status %s. Check the payment in the MONEI Dashboard before you try again.', 'monei' ),
					$result->getStatus()
				)
			);
		} catch ( Exception $e ) {
			$this->log( 'Refund error: ' . $e->getMessage(), 'error' );
			$order->add_order_note( __( 'Refund error: ', 'monei' ) . $e->getMessage() );
		}
		return false;
	}

	/**
	 * Checbox to save CC on checkout.
	 */
	public function save_payment_method_checkbox() {
		printf(
			'<p class="form-row woocommerce-SavedPaymentMethods-saveNew">
				<input id="wc-%1$s-new-payment-method" name="wc-%1$s-new-payment-method" type="checkbox" value="true" style="width:auto;" />
				<label for="wc-%1$s-new-payment-method" style="display:inline;">%2$s</label>
			</p>',
			esc_attr( $this->id ),
			esc_html( apply_filters( 'wc_monei_save_to_account_text', __( 'Save payment information to my account for future purchases.', 'monei' ) ) )
		);
	}

	/**
	 * If user has selected a saved payment method, we will return it's id.
	 *
	 * @return int|false
	 */
	protected function get_payment_token_id_if_selected() {
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return ( isset( $_POST[ 'wc-' . $this->id . '-payment-token' ] ) ) ? filter_var( wp_unslash( $_POST[ 'wc-' . $this->id . '-payment-token' ] ), FILTER_SANITIZE_NUMBER_INT ) : false;  // WPCS: CSRF ok.
	}

	/**
	 * Failure result when the selected saved token is not the current user's.
	 *
	 * Returns a result instead of throwing: callers run this outside their `try`, and
	 * nothing catches an exception on the express checkout path.
	 *
	 * @param WC_Order $order Order being paid.
	 *
	 * @return array|null Failure result, or null when no token is selected or the token is the user's.
	 */
	protected function saved_token_failure( WC_Order $order ): ?array {
		$token_id = $this->get_payment_token_id_if_selected();
		if ( ! $token_id ) {
			return null;
		}

		$token = WC_Payment_Tokens::get( $token_id );
		if ( PaymentTokenGuard::belongs_to( $token ? $token->get_user_id() : null, get_current_user_id() ) ) {
			return null;
		}

		$this->log( sprintf( 'Saved token %s rejected for order %d: not owned by the current user.', $token_id, $order->get_id() ), 'error' );
		wc_add_notice( __( 'This payment method is not available.', 'monei' ), 'error' );

		return array( 'result' => 'failure' );
	}

	/**
	 * Resolved from the container, not injected: injection would change the constructors of this class and its 6 subclasses.
	 *
	 * @return CustomerService|null Null when the service cannot be built; the payment then goes ahead without customerId.
	 */
	protected function customer_service(): ?CustomerService {
		try {
			return ContainerProvider::getContainer()->get( CustomerService::class );
		} catch ( Throwable $e ) {
			$this->log( '[MONEI Customers] Customer service is not available: ' . $e->getMessage(), 'error' );
			return null;
		}
	}

	/**
	 * IF user has selected save payment method checkbox in checkout.
	 *
	 * @return bool
	 */
	protected function get_save_payment_card_checkbox() {
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce handles nonce verification before process_payment()
		return isset( $_POST[ 'wc-' . $this->id . '-new-payment-method' ] ) && filter_var( wp_unslash( $_POST[ 'wc-' . $this->id . '-new-payment-method' ] ), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );  // WPCS: CSRF ok.
	}

	/**
	 * On updated_checkout, we need thew new total cart in order to update cofidis plugin.
	 *
	 * @param array $fragments
	 *
	 * @return array
	 */
	protected function add_cart_total_fragments( $fragments ) {
		if ( null === WC()->cart ) {
			return $fragments;
		}

		$fragments['monei_new_total'] = monei_price_format( WC()->cart->get_total( false ) );
		return $fragments;
	}

	/**
	 * Log a message using the appropriate log level
	 *
	 * @param string|array|callable $message Message to log, or callable for lazy evaluation.
	 * @param string                $level Legacy level parameter ('debug'|'warning'|'error') - mapped to new severity levels.
	 */
	protected function log( $message, $level = 'debug' ) {
		// Map legacy string levels to new severity levels
		$severity_map = array(
			'debug'   => WC_Monei_Logger::LEVEL_INFO,
			'info'    => WC_Monei_Logger::LEVEL_INFO,
			'warning' => WC_Monei_Logger::LEVEL_WARNING,
			'error'   => WC_Monei_Logger::LEVEL_ERROR,
		);

		$severity = isset( $severity_map[ $level ] ) ? $severity_map[ $level ] : WC_Monei_Logger::LEVEL_INFO;
		WC_Monei_Logger::log( $message, $severity );
	}

	/**
	 * Setting checks when saving.
	 *
	 * @param $is_post
	 * @return bool
	 */
	public function checks_before_save( $is_post ) {
		if ( $is_post ) {
			// Check if API key is saved in general settings
			if ( ! $this->apiKeyService->has_credentials() ) {
				WC_Admin_Settings::add_error( __( 'MONEI API Key or Account ID is missing.', 'monei' ) . ' ' . __( 'The checkout does not show this payment method until you add them.', 'monei' ) );
			}
		}
		return $is_post;
	}

	public function getApiKey() {
		return $this->apiKeyService->get_api_key();
	}

	public function getAccountId() {
		return $this->apiKeyService->get_account_id();
	}

	public function getTestmode() {
		return $this->apiKeyService->is_test_mode();
	}

	/**
	 * Frontend MONEI generated flag for block checkout processing.
	 *
	 * @return boolean
	 */
	public function isBlockCheckout() {
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return ( isset( $_POST['monei_is_block_checkout'] ) ) ? wc_clean( wp_unslash( $_POST['monei_is_block_checkout'] ) ) === 'yes' : false;  // WPCS: CSRF ok.
	}

	/**
	 * Check if the checkout page is using WooCommerce Blocks.
	 * Used for script enqueuing to differentiate between classic and blocks checkout.
	 *
	 * @return bool
	 */
	public function is_block_checkout_page() {
		// Order-pay and add payment method pages are always classic
		if ( is_checkout_pay_page() || is_add_payment_method_page() ) {
			return false;
		}
		if ( ! is_checkout() ) {
			return false;
		}
		if ( ! class_exists( 'WC_Blocks_Utils' ) ) {
			return false;
		}
		// Check if the checkout block is present
		$has_block = WC_Blocks_Utils::has_block_in_page( wc_get_page_id( 'checkout' ), 'woocommerce/checkout' );

		// Additional check: see if the traditional checkout shortcode is present
		$checkout_page = get_post( wc_get_page_id( 'checkout' ) );
		$has_shortcode = $checkout_page ? has_shortcode( $checkout_page->post_content, 'woocommerce_checkout' ) : false;

		// If the block is present and the shortcode is not, we can be more confident it's a block checkout
		return $has_block && ! $has_shortcode;
	}

	/**
	 * Default JSON style of the express checkout button.
	 *
	 * Declared here so express code can read it off any gateway; a gateway whose wallet
	 * takes different style keys overrides it.
	 * ⚠️ Heights need a CSS unit — monei.js discards unitless values.
	 */
	const DEFAULT_EXPRESS_BUTTON_STYLE = '{"height": "50px"}';

	/**
	 * Express checkout surfaces, and the labels shown in the settings multiselect.
	 *
	 * Single source of truth for the location keys: the settings files build the
	 * multiselect from it and the gating helper validates against it.
	 *
	 * @return array<string, string>
	 */
	public static function get_express_location_options() {
		return array(
			'product'  => __( 'Product page', 'monei' ),
			'cart'     => __( 'Cart page', 'monei' ),
			'checkout' => __( 'Checkout page', 'monei' ),
		);
	}

	/**
	 * Whether express checkout is enabled for a given surface.
	 *
	 * Shared gating helper for every express checkout entry point. Returns false
	 * unless the merchant opted in AND selected that location. Gateways without
	 * express settings always return false, because both options resolve empty.
	 *
	 * @param string $location A key of self::get_express_location_options().
	 * @return bool
	 */
	public function is_express_enabled_at( $location ) {
		if ( ! isset( self::get_express_location_options()[ $location ] ) ) {
			return false;
		}

		if ( 'yes' !== $this->get_option( 'express_enabled' ) ) {
			return false;
		}

		$locations = (array) $this->get_option( 'express_locations', array() );

		return in_array( $location, $locations, true );
	}

	/**
	 * Frontend MONEI generated token.
	 *
	 * @return false|string
	 */
	public function get_frontend_generated_monei_token() {
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return ( isset( $_POST['monei_payment_token'] ) ) ? wc_clean( wp_unslash( $_POST['monei_payment_token'] ) ) : false;  // WPCS: CSRF ok.
	}

	/**
	 * @return float|int|string|null
	 */
	public function determineTheTotalAmountToBePassed() {
		$total = null;
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( is_wc_endpoint_url( 'order-pay' ) && isset( $_GET['key'] ) ) {
			// If on the pay for order page, get the order total
			// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$order_id = wc_get_order_id_by_order_key( wc_clean( wp_unslash( $_GET['key'] ) ) );
			if ( $order_id ) {
				$order = wc_get_order( $order_id );
				$total = $order ? $order->get_total() : 0;
			}
		} else {
			// Otherwise, use the cart total
			$total = WC()->cart !== null ? WC()->cart->get_total( false ) : 0;
		}
		return $total;
	}
}
