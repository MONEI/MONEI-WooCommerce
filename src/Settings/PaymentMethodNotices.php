<?php

namespace Monei\Settings;

use Monei\Repositories\PaymentMethodsRepository;
use Monei\Services\ApiKeyService;
use Monei\Services\PaymentMethodFormatter;
use Monei\Services\PaymentMethodsService;

/**
 * What the admin pages say about the payment methods that are on in MONEI.
 */
class PaymentMethodNotices {

	/** Nonce action and query parameter of the "Refresh payment methods" button. */
	public const REFRESH_ACTION = 'monei_payment_methods_refresh';

	/**
	 * User option with the gateways that the user turned on where no page can show that they are off in MONEI:
	 * array{gateway_ids: string[], next_call: int}.
	 */
	private const CHECK_OPTION = 'monei_payment_methods_check';

	private PaymentMethodFormatter $formatter;
	private PaymentMethodsRepository $repository;
	private ApiKeyService $api_keys;

	public function __construct( PaymentMethodFormatter $formatter, PaymentMethodsRepository $repository, ApiKeyService $api_keys ) {
		$this->formatter  = $formatter;
		$this->repository = $repository;
		$this->api_keys   = $api_keys;
	}

	/**
	 * Ask MONEI when a merchant turns a gateway on or off: on its settings page, in the payments list or through the
	 * REST API.
	 */
	public function init(): void {
		foreach ( self::getGatewayIds() as $gateway_id ) {
			add_filter(
				'pre_update_option_' . self::getSettingsOption( $gateway_id ),
				function ( $value, $old_value ) use ( $gateway_id ) {
					$is_on = self::isEnabled( $value );
					if ( self::isEnabled( $old_value ) !== $is_on ) {
						$this->checkSwitch( $gateway_id, $is_on );
					}
					return $value;
				},
				10,
				2
			);
		}
		// Before the rejected-key notice at 10: that one reads the storage, and this one can store a new answer.
		add_action( 'admin_notices', array( $this, 'printSwitchNotice' ), 9 );
	}

	/**
	 * After a switch in the payments list or the REST API, tell the merchant on the next admin page which of the
	 * gateways are off in MONEI.
	 */
	public function printSwitchNotice(): void {
		$check = get_user_option( self::CHECK_OPTION );
		if ( ! is_array( $check ) || ! current_user_can( 'manage_woocommerce' ) || $this->isNoticeHidden() ) {
			return;
		}
		$gateway_ids = array_values( array_intersect( $check['gateway_ids'], self::getGatewayIdsOn() ) );
		if ( ! $gateway_ids ) {
			self::removeFromCheck( $check['gateway_ids'] );
			return;
		}
		if ( $check['next_call'] > time() || ! $this->api_keys->has_credentials() ) {
			return;
		}
		$answer = $this->repository->refresh();
		if ( ! PaymentMethodsRepository::isAnswer( $answer['result'] ) ) {
			// Without a wait, an outage would slow each admin page.
			self::saveCheck( self::readStoredCheck()['gateway_ids'], time() + 5 * MINUTE_IN_SECONDS );
			return;
		}
		self::removeFromCheck( $check['gateway_ids'] );
		$text = $this->getText( $answer, $gateway_ids );
		if ( '' !== $text ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $text ) . '</p></div>';
		}
	}

	/**
	 * The gateways that are on in WooCommerce.
	 *
	 * @return string[]
	 */
	public static function getGatewayIdsOn(): array {
		return array_values(
			array_filter(
				self::getGatewayIds(),
				function ( string $gateway_id ): bool {
					return self::isEnabled( get_option( self::getSettingsOption( $gateway_id ) ) );
				}
			)
		);
	}

	/**
	 * Whether this is the settings page of a MONEI payment method, and that page asks MONEI and shows the answer.
	 */
	public function isMethodPageWithAnswer(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only picks the page to print on.
		$section = isset( $_GET['section'] ) ? sanitize_title( wp_unslash( $_GET['section'] ) ) : '';
		return isset( $_GET['page'], $_GET['tab'] ) && 'wc-settings' === $_GET['page'] && 'checkout' === $_GET['tab']
			&& isset( PaymentMethodsService::GATEWAY_METHODS[ $section ] )
			&& $this->api_keys->has_credentials() && PaymentMethodsService::isCurrencySupported();
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Whether this request is a click on the "Refresh payment methods" button by a shop admin, and the shop can ask
	 * MONEI.
	 */
	public function isRefreshRequested(): bool {
		// The settings form posts to the URL of the page, so after a click the nonce is also in the URL of a save.
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
			&& isset( $_GET[ self::REFRESH_ACTION ] )
			&& current_user_can( 'manage_woocommerce' )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET[ self::REFRESH_ACTION ] ) ), self::REFRESH_ACTION )
			&& $this->api_keys->has_credentials();
	}

	/**
	 * The text for an answer of MONEI. Plain text: escape it on output.
	 *
	 * @param array{result: string, paymentMethods: string[]} $answer      Answer of PaymentMethodsRepository::refresh() or refreshAfterSave().
	 * @param string[]                                        $gateway_ids The gateways that the merchant wants to use.
	 * @return string Empty when there is nothing to say.
	 */
	public function getText( array $answer, array $gateway_ids ): string {
		switch ( $answer['result'] ) {
			case PaymentMethodsRepository::KEY_REJECTED:
				return __( 'MONEI rejected the API key.', 'monei' );
			case PaymentMethodsRepository::NO_ANSWER:
				return __( 'MONEI did not answer. Try again in a minute. If this continues, enter the API key again in the MONEI settings.', 'monei' );
			case PaymentMethodsRepository::NONE:
				$text = __( 'No payment method is on in MONEI.', 'monei' );
				break;
			default:
				$names = $this->getNamesOfMethodsOff( $answer['paymentMethods'], $gateway_ids );
				if ( ! $names ) {
					return '';
				}
				/* translators: %s: names of payment methods, for example "Bizum, PayPal". */
				$text = sprintf( __( 'Not on in MONEI: %s.', 'monei' ), implode( ', ', $names ) );
		}

		return implode(
			' ',
			array(
				$text,
				__( 'Turn on payment methods in the MONEI Dashboard.', 'monei' ),
				self::getRecentChangeText(),
			)
		);
	}

	/**
	 * The text after a click on the "Refresh payment methods" button. Plain text: escape it on output.
	 *
	 * @param array{result: string, paymentMethods: string[]} $answer Answer of PaymentMethodsRepository::refresh() in this request.
	 */
	public function getRefreshText( array $answer ): string {
		$gateway_ids = array_keys( PaymentMethodsService::GATEWAY_METHODS );
		if ( ! PaymentMethodsRepository::isAnswer( $answer['result'] ) ) {
			return $this->getText( $answer, $gateway_ids );
		}
		/* translators: %s: time of day, for example "14:32". */
		$time  = sprintf( __( 'MONEI answered at %s.', 'monei' ), wp_date( get_option( 'time_format' ) ) );
		$names = array_map( array( $this, 'getMethodName' ), self::getMethodsOn( $answer ) );
		if ( ! $names ) {
			return $time . ' ' . $this->getText( $answer, $gateway_ids );
		}
		/* translators: %s: names of payment methods, for example "Bizum, PayPal". */
		$text = sprintf( __( 'On in MONEI: %s.', 'monei' ), implode( ', ', $names ) );
		return implode( ' ', array( $time, $text, self::getRecentChangeText() ) );
	}

	/**
	 * The style of a notice with the text of getText().
	 *
	 * @param array{result: string, paymentMethods: string[]} $answer
	 * @return string 'error' or 'warning'.
	 */
	public static function getNoticeType( array $answer ): string {
		return PaymentMethodsRepository::KEY_REJECTED === $answer['result'] ? 'error' : 'warning';
	}

	/**
	 * The style of a notice with the text of getRefreshText().
	 *
	 * @param array{result: string, paymentMethods: string[]} $answer
	 * @return string 'success', 'error' or 'warning'.
	 */
	public static function getRefreshNoticeType( array $answer ): string {
		return self::getMethodsOn( $answer ) ? 'success' : self::getNoticeType( $answer );
	}

	/**
	 * The methods of the plugin that are on in MONEI.
	 *
	 * @param array{result: string, paymentMethods: string[]} $answer
	 * @return string[]
	 */
	private static function getMethodsOn( array $answer ): array {
		return array_values( array_intersect( PaymentMethodsService::GATEWAY_METHODS, $answer['paymentMethods'] ) );
	}

	private static function getRecentChangeText(): string {
		return __( 'Changed it in MONEI less than a minute ago? Try again in a minute.', 'monei' );
	}

	private function checkSwitch( string $gateway_id, bool $is_on ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! $this->api_keys->has_credentials() ) {
			return;
		}
		$answer = $this->repository->refreshAfterSave();
		// The settings page of the method shows the answer itself.
		$has_page = ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( ! $is_on || $has_page || ! PaymentMethodsRepository::isAnswer( $answer['result'] ) || PaymentMethodsService::isMethodOn( $gateway_id, $answer['paymentMethods'] ) ) {
			return;
		}
		self::saveCheck( array_values( array_unique( array_merge( self::readStoredCheck()['gateway_ids'], array( $gateway_id ) ) ) ), 0 );
	}

	/**
	 * The check in the database. WordPress keeps user options in memory for the whole request, and another request of
	 * the user can change the check after this one loaded it.
	 *
	 * @return array{gateway_ids: string[], next_call: int}
	 */
	private static function readStoredCheck(): array {
		wp_cache_delete( get_current_user_id(), 'user_meta' );
		$check = get_user_option( self::CHECK_OPTION );

		return is_array( $check ) ? $check : array(
			'gateway_ids' => array(),
			'next_call'   => 0,
		);
	}

	/**
	 * @param string[] $gateway_ids
	 */
	private static function removeFromCheck( array $gateway_ids ): void {
		$stored = self::readStoredCheck();
		self::saveCheck( array_values( array_diff( $stored['gateway_ids'], $gateway_ids ) ), $stored['next_call'] );
	}

	/**
	 * @param string[] $gateway_ids
	 * @param int      $next_call   Time before which the plugin does not ask MONEI again.
	 */
	private static function saveCheck( array $gateway_ids, int $next_call ): void {
		if ( ! $gateway_ids ) {
			delete_user_option( get_current_user_id(), self::CHECK_OPTION );
			return;
		}
		update_user_option(
			get_current_user_id(),
			self::CHECK_OPTION,
			array(
				'gateway_ids' => $gateway_ids,
				'next_call'   => $next_call,
			)
		);
	}

	/**
	 * Whether this admin page hides the notices of plugins, or is a MONEI page that shows its own answer.
	 */
	private function isNoticeHidden(): bool {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only picks the page to print on.
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return 'wc-admin' === $page
			|| 'site-editor.php' === $pagenow
			|| ( $screen && $screen->is_block_editor() )
			|| ( 'wc-settings' === $page && 'monei_settings' === $tab )
			|| $this->isMethodPageWithAnswer();
	}

	/**
	 * @return string[]
	 */
	private static function getGatewayIds(): array {
		// The map has Google Pay under an ID that is not a gateway.
		return array_values( array_diff( array_keys( PaymentMethodsService::GATEWAY_METHODS ), array( 'monei_google' ) ) );
	}

	private static function getSettingsOption( string $gateway_id ): string {
		return 'woocommerce_' . $gateway_id . '_settings';
	}

	/**
	 * @param mixed $settings Settings of a gateway. Not an array when the shop never saved them.
	 */
	private static function isEnabled( $settings ): bool {
		return is_array( $settings ) && 'yes' === ( $settings['enabled'] ?? 'no' );
	}

	private function getMethodName( string $method ): string {
		// The other names are brands.
		return 'card' === $method ? __( 'Card', 'monei' ) : $this->formatter->format_payment_method_name( $method );
	}

	/**
	 * @param string[] $payment_methods
	 * @param string[] $gateway_ids
	 * @return string[]
	 */
	private function getNamesOfMethodsOff( array $payment_methods, array $gateway_ids ): array {
		$names = array();
		foreach ( PaymentMethodsService::GATEWAY_METHODS as $gateway_id => $method ) {
			if ( in_array( $gateway_id, $gateway_ids, true ) && ! PaymentMethodsService::isMethodOn( $gateway_id, $payment_methods ) ) {
				$names[] = $this->getMethodName( $method );
			}
		}
		return $names;
	}
}
