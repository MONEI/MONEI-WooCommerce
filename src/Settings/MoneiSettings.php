<?php

namespace Monei\Settings;

use Monei\Core\Container;
use Monei\Repositories\PaymentMethodsRepository;
use Monei\Services\agent\AgentRegistration;
use Monei\Services\agent\AgentRoutes;
use Monei\Services\ApiKeyService;
use Monei\Services\webmcp\WebMcpAssets;
use WC_Admin_Settings;
use WC_Settings_Page;

class MoneiSettings extends WC_Settings_Page {

	protected Container $container;
	/** @var ApiKeyService */
	private $apiKeyService;
	/** @var array{result: string, paymentMethods: string[]}|null The answer of MONEI to the save of this request. */
	private $save_answer = null;

	public function __construct( Container $container ) {
		$this->id            = 'monei_settings';
		$this->label         = __( 'MONEI Settings', 'monei' );
		$this->container     = $container;
		$this->apiKeyService = $container->get( ApiKeyService::class );
		parent::__construct();
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'admin_footer', array( $this, 'print_disconnect_form' ) );
	}

	public function get_settings() {
		$settings = array(
			array(
				'title' => __( 'MONEI Settings', 'monei' ),
				'type'  => 'title',
				'id'    => 'monei_settings_title',
			),
			array(
				'title'   => __( 'API Key Mode', 'monei' ),
				'type'    => 'select',
				'desc'    => __( 'Set to Live to use the production environment.', 'monei' ),
				'id'      => 'monei_apikey_mode',
				'default' => 'test',
				'options' => array(
					'test' => __( 'Test', 'monei' ),
					'live' => __( 'Live', 'monei' ),
				),
			),
			array(
				'title'       => __( 'Test Account ID *', 'monei' ),
				'type'        => 'text',
				'desc'        => __( 'Your MONEI Test Account ID. Available at your MONEI dashboard.', 'monei' ),
				'id'          => 'monei_test_accountid',
				'default'     => '',
				'class'       => 'monei-account-id-field monei-test-account-id-field',
				'placeholder' => '9b1deb4d-3b7d-4bad-9bdd-2b0c11b3dcb6d',
			),
			array(
				'title'       => __( 'Live Account ID *', 'monei' ),
				'type'        => 'text',
				'desc'        => __( 'Your MONEI Account ID. Available at your MONEI dashboard.', 'monei' ),
				'id'          => 'monei_live_accountid',
				'default'     => '',
				'class'       => 'monei-account-id-field monei-live-account-id-field',
				'placeholder' => 'f47ac10b-58cc-4372-a567-0e02b2c3d479',
			),
			array(
				'title'       => __( 'Test API Key *', 'monei' ),
				'type'        => 'password',
				'desc'        => __( 'Your MONEI Test API Key. Available at your MONEI dashboard.', 'monei' ),
				'id'          => 'monei_test_apikey',
				'default'     => '',
				'class'       => 'monei-api-key-field monei-test-api-key-field',
				'placeholder' => 'pk_test_d3m0t3stk3yf0rd3v3l0pm3ntus4g3',
			),
			array(
				'title'       => __( 'Live API Key *', 'monei' ),
				'type'        => 'password',
				'desc'        => __( 'Your MONEI API Key. Available at your MONEI dashboard.', 'monei' ),
				'id'          => 'monei_live_apikey',
				'default'     => '',
				'class'       => 'monei-api-key-field monei-live-api-key-field',
				'placeholder' => 'pk_live_7h3m4n1f3st0k3yf0r3x4mpl3purp0s3',
			),
			array(
				'title'   => __( 'What to do after payment?', 'monei' ),
				'type'    => 'select',
				'desc'    => __( 'Choose what to do after the customer pays the order. This setting applies to all MONEI payment methods.', 'monei' ),
				'default' => 'processing',
				'id'      => 'monei_orderdo',
				'options' => array(
					'processing' => __( 'Mark as Processing (Recommended)', 'monei' ),
					'completed'  => __( 'Mark as Complete', 'monei' ),
				),
			),
			array(
				'title'   => __( 'Payment Action', 'monei' ),
				'type'    => 'select',
				'desc'    => __( 'Choose payment flow: Immediate charge or Pre-authorization.<br>Pre-authorization is supported for: Card, Apple Pay, Google Pay, PayPal.<br>Not supported for: MBWay, Multibanco.', 'monei' ),
				'default' => 'no',
				'id'      => 'monei_pre_authorize',
				'options' => array(
					'no'  => __( 'Sale (Immediate charge)', 'monei' ),
					'yes' => __( 'Authorization (Pre-authorization)', 'monei' ),
				),
			),
			array(
				'title'   => __( 'Log Level', 'monei' ),
				'type'    => 'select',
				'desc'    => __( 'Set minimum log level. Only messages at or above this level will be logged.<br>Logs are available in WooCommerce > Status > Logs > Select MONEI Logs.<br>WARNING: INFO level may impact performance.', 'monei' ),
				'id'      => 'monei_log_level',
				'default' => '3',
				'options' => array(
					'1' => __( 'INFO - All messages (Debug mode)', 'monei' ),
					'2' => __( 'WARNING - Warnings and errors only', 'monei' ),
					'3' => __( 'ERROR - Errors only (Recommended)', 'monei' ),
					'4' => __( 'NONE - Disable logging', 'monei' ),
				),
			),
			array(
				'title'   => __( 'WebMCP for browser agents', 'monei' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Give AI agents in the browser the MONEI tools to read the checkout and submit the order. Turn it off to remove these tools from your store.', 'monei' ),
				'id'      => WebMcpAssets::OPTION,
				'default' => 'yes',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'monei_settings_sectionend',
			),
		);

		// The page never holds a connected key: its field stays empty, and an empty save keeps the key.
		foreach ( ConnectHandler::connect_service()->api_keys() as $mode => $key ) {
			if ( 0 !== strpos( $key, 'mk_' ) ) {
				continue;
			}
			foreach ( $settings as $index => $field ) {
				if ( "monei_{$mode}_apikey" === ( $field['id'] ?? '' ) ) {
					$settings[ $index ]['value']             = '';
					$settings[ $index ]['placeholder']       = '•••• ' . substr( $key, -4 );
					$settings[ $index ]['desc']              = __( 'Set by Connect with MONEI. Leave empty to keep this key.', 'monei' );
					$settings[ $index ]['custom_attributes'] = array( 'autocomplete' => 'new-password' );
				}
			}
		}

		return apply_filters( 'woocommerce_get_settings_' . $this->id, $settings );
	}

	public function output() {
		$data = array(
			'moneiIconUrl'    => WC_Monei()->image_url( 'monei-logo.svg' ),
			'welcomeString'   => __( 'Welcome to MONEI! Enhance your payment processing experience with our seamless integration', 'monei' ),
			'dashboardString' => __( 'Go to Dashboard', 'monei' ),
			'supportString'   => __( 'Support', 'monei' ),
			'reviewString'    => __( 'Leave a review', 'monei' ),
		);

		$templateManager = $this->container->get( 'Monei\Templates\TemplateManager' );
		$template        = $templateManager->getTemplate( 'monei-settings-header' );
		if ( $template ) {
			$template->render( $data );
		}
		$this->render_save_answer();
		$this->render_connect_section();
		$this->render_payment_methods_refresh();
		$settings = $this->get_settings();
		WC_Admin_Settings::output_fields( $settings );
		$this->render_agent_settings();
	}

	public function save() {
		$connect = ConnectHandler::connect_service();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC_Admin_Settings::save() checked the nonce.
		$fingerprints = isset( $_POST['monei_key_fingerprint'] ) && is_array( $_POST['monei_key_fingerprint'] ) ? map_deep( wp_unslash( $_POST['monei_key_fingerprint'] ), 'sanitize_text_field' ) : array();
		$changed      = $connect->modes_changed_since( $fingerprints );
		$posted_keys  = array();
		foreach ( array( 'live', 'test' ) as $mode ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC_Admin_Settings::save() checked the nonce.
			$posted_keys[ $mode ] = isset( $_POST[ "monei_{$mode}_apikey" ] ) ? sanitize_text_field( wp_unslash( $_POST[ "monei_{$mode}_apikey" ] ) ) : '';
		}
		$keys_before        = $connect->api_keys();
		$credentials_before = self::get_credentials();
		$settings           = $this->get_settings();
		$skipped            = array();
		if ( $changed ) {
			// A connect can also set the mode.
			$skipped[] = 'monei_apikey_mode';
			foreach ( $changed as $mode ) {
				$skipped[] = "monei_{$mode}_accountid";
				$skipped[] = "monei_{$mode}_apikey";
			}
			WC_Admin_Settings::add_error( __( 'The MONEI keys changed in another tab, so the key fields were not saved. Reload this page.', 'monei' ) );
		}
		foreach ( $connect->scoped_modes_left_empty( $posted_keys ) as $mode ) {
			$skipped[] = "monei_{$mode}_apikey";
		}
		$settings = array_filter(
			$settings,
			function ( $field ) use ( $skipped ) {
				return ! in_array( $field['id'] ?? '', $skipped, true );
			}
		);
		WC_Admin_Settings::save_fields( $settings );
		$registration = $this->container->get( AgentRegistration::class );
		$registration->clear_availability();
		$keys_after = $connect->api_keys();
		foreach ( $keys_before as $mode => $old_key ) {
			if ( 0 === strpos( $old_key, 'mk_' ) && $old_key !== $keys_after[ $mode ]
				&& ! $registration->retire_mode( $mode, $old_key, true ) ) {
				WC_Admin_Settings::add_error( AgentRegistration::disable_warning() );
			}
		}
		$connect->forget_secrets_of_changed_keys( $keys_before );
		$this->apiKeyService->update_keys();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the settings form nonce.
		if ( isset( $_POST['monei_agent_settings_present'] ) && ( ! $changed || ! isset( $_POST['monei_agent_enabled'] ) )
			&& ! $registration->save_toggle( isset( $_POST['monei_agent_enabled'] ) ) ) {
			WC_Admin_Settings::add_error( __( 'Agent sales could not be turned on. Refresh AI agent availability and try again.', 'monei' ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		PaymentMethodsRepository::forget( $keys_before, $keys_after );
		if ( self::get_credentials() !== $credentials_before && $this->apiKeyService->has_credentials() ) {
			$this->save_answer = $this->container->get( PaymentMethodsRepository::class )->refreshAfterSave();
			// output() shows this answer. The stored one can be older and say the opposite.
			remove_action( 'admin_notices', array( WC_Monei(), 'api_key_rejected_notice' ) );
		}
	}

	/**
	 * The stored options that decide which payment methods MONEI returns.
	 *
	 * @return string[]
	 */
	private static function get_credentials(): array {
		return array(
			get_option( 'monei_apikey_mode', 'test' ),
			get_option( 'monei_test_accountid', '' ),
			get_option( 'monei_test_apikey', '' ),
			get_option( 'monei_live_accountid', '' ),
			get_option( 'monei_live_apikey', '' ),
		);
	}

	private function render_save_answer(): void {
		if ( ! $this->save_answer ) {
			return;
		}
		$text = $this->container->get( PaymentMethodNotices::class )->getText( $this->save_answer, PaymentMethodNotices::getGatewayIdsOn() );
		if ( '' !== $text ) {
			echo '<div class="notice notice-' . esc_attr( PaymentMethodNotices::getNoticeType( $this->save_answer ) ) . ' inline"><p>' . esc_html( $text ) . '</p></div>';
		}
	}

	private function render_payment_methods_refresh(): void {
		if ( ! $this->apiKeyService->has_credentials() ) {
			return;
		}
		$notices = $this->container->get( PaymentMethodNotices::class );
		if ( $notices->isRefreshRequested() ) {
			$answer = $this->container->get( PaymentMethodsRepository::class )->refresh();
			echo '<div class="notice notice-' . esc_attr( PaymentMethodNotices::getRefreshNoticeType( $answer ) ) . ' inline"><p>' . esc_html( $notices->getRefreshText( $answer ) ) . '</p></div>';
		}
		$refresh_url = wp_nonce_url( ConnectHandler::settings_url(), PaymentMethodNotices::REFRESH_ACTION, PaymentMethodNotices::REFRESH_ACTION );
		echo '<p><a class="button" href="' . esc_url( $refresh_url ) . '">' . esc_html__( 'Refresh payment methods', 'monei' ) . '</a></p>';
	}

	private function render_agent_settings(): void {
		$registration = $this->container->get( AgentRegistration::class );
		if ( isset( $_GET['monei_agent_refresh'] ) && current_user_can( 'manage_woocommerce' )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['monei_agent_refresh'] ) ), 'monei_agent_refresh' ) ) {
			$registration->clear_availability();
		}
		$refresh_url = wp_nonce_url( ConnectHandler::settings_url(), 'monei_agent_refresh', 'monei_agent_refresh' );
		echo '<p><a href="' . esc_url( $refresh_url ) . '">' . esc_html__( 'Refresh AI agent availability', 'monei' ) . '</a></p>';
		if ( $registration->take_disable_warning() ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( AgentRegistration::disable_warning() ) . '</p></div>';
		}
		foreach ( $registration->errors() as $error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $error ) . '</p></div>';
		}
		if ( ! $registration->is_available() ) {
			return;
		}
		$state = $registration->state( $registration->mode() );
		?>
		<input type="hidden" name="monei_agent_settings_present" value="1">
		<p>
			<label for="monei_agent_enabled">
				<input type="checkbox" id="monei_agent_enabled" name="monei_agent_enabled" value="1" <?php checked( $registration->is_enabled() ); ?>>
				<?php esc_html_e( 'Sell through AI agents', 'monei' ); ?>
			</label>
		</p>
		<?php if ( $registration->needs_reconnect() ) : ?>
			<p class="notice notice-warning inline"><?php esc_html_e( 'Reconnect with MONEI', 'monei' ); ?></p>
		<?php endif; ?>
		<?php if ( $registration->is_registered( $registration->mode() ) ) : ?>
			<p><a href="<?php echo esc_url( $state['profileUrl'] ); ?>"><?php esc_html_e( 'Agent shop profile', 'monei' ); ?></a></p>
			<p><a href="<?php echo esc_url( AgentRoutes::feed_url() ); ?>"><?php esc_html_e( 'OpenAI product feed', 'monei' ); ?></a></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Connect or "Use manual keys", Disconnect, and the last 4 characters of the key in use.
	 */
	private function render_connect_section(): void {
		$messages = get_option( ConnectHandler::MESSAGES_OPTION, array() );
		if ( $messages ) {
			delete_option( ConnectHandler::MESSAGES_OPTION );
			foreach ( (array) $messages as $message ) {
				echo '<div class="notice notice-info inline"><p>' . esc_html( $message ) . '</p></div>';
			}
		}
		$api_key     = $this->apiKeyService->get_api_key();
		$can_connect = null !== ConnectHandler::redirect_uri();
		?>
		<?php // Connect is the main flow: monei-settings.js collapses the manual key fields while it is available. ?>
		<div id="monei-connect-section" data-manual-keys="<?php echo $can_connect ? 'closed' : 'open'; ?>">
		<?php // A save compares these with the stored keys: a connect in another tab must not be undone by this form. ?>
		<?php foreach ( ConnectHandler::connect_service()->key_fingerprints() as $mode => $fingerprint ) : ?>
			<input type="hidden" name="monei_key_fingerprint[<?php echo esc_attr( $mode ); ?>]" value="<?php echo esc_attr( $fingerprint ); ?>">
		<?php endforeach; ?>
		<h2><?php esc_html_e( 'Connect with MONEI', 'monei' ); ?></h2>
		<p>
			<?php if ( $can_connect ) : ?>
				<a id="monei-connect" class="button button-primary" target="_blank" rel="noopener"
					href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=monei_connect_start' ), 'monei_connect_start' ) ); ?>"><?php esc_html_e( 'Connect with MONEI', 'monei' ); ?></a>
			<?php else : ?>
				<span id="monei-connect-manual"><?php esc_html_e( 'Use manual keys. Connect with MONEI needs a public HTTPS address for this shop.', 'monei' ); ?></span>
			<?php endif; ?>
			<?php if ( ConnectHandler::connect_service()->is_connected() ) : ?>
				<?php // A submit of the settings form would be its default button: Enter in a key field would disconnect. ?>
				<button type="submit" id="monei-disconnect" class="button" form="<?php echo esc_attr( ConnectHandler::DISCONNECT_FORM_ID ); ?>"><?php esc_html_e( 'Disconnect', 'monei' ); ?></button>
			<?php endif; ?>
		</p>
		<?php if ( '' !== $api_key ) : ?>
			<p id="monei-key-in-use">
				<?php
				printf(
					/* translators: 1: Test or Live, 2: last 4 characters of the API key. */
					esc_html__( 'Key in use (%1$s): ending in %2$s', 'monei' ),
					esc_html( $this->apiKeyService->is_test_mode() ? __( 'Test', 'monei' ) : __( 'Live', 'monei' ) ),
					esc_html( substr( $api_key, -4 ) )
				);
				?>
			</p>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( ConnectHandler::DASHBOARD_KEYS_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Manage and revoke API keys in the MONEI Dashboard', 'monei' ); ?></a></p>
		<?php if ( $can_connect ) : ?>
			<p><a href="#" id="monei-manual-keys-toggle"><?php esc_html_e( 'Enter API keys manually', 'monei' ); ?></a></p>
		<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The Disconnect form, outside the WooCommerce settings form, on the MONEI tab only.
	 */
	public function print_disconnect_form(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the page to print on.
		if ( ! isset( $_GET['tab'] ) || 'monei_settings' !== $_GET['tab'] ) {
			return;
		}
		?>
		<form id="<?php echo esc_attr( ConnectHandler::DISCONNECT_FORM_ID ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=monei_disconnect' ) ); ?>">
			<?php wp_nonce_field( 'monei_disconnect', '_monei_disconnect_nonce' ); ?>
		</form>
		<?php
	}

	public function enqueue_admin_scripts( $hook ) {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();

		// Ensure we're on the WooCommerce settings page
		if ( $screen->id !== 'woocommerce_page_wc-settings' ) {
			return;
		}

		$plugin_url = plugin_dir_url( dirname( __DIR__ ) );
		wp_enqueue_style(
			'monei-admin-css',
			$plugin_url . 'public/css/monei-admin.css',
			array(),
			MONEI_VERSION
		);
		wp_register_script(
			'monei-admin-script',
			$plugin_url . 'public/js/monei-settings.min.js',
			array( 'jquery' ),
			WC_Monei()->version,
			true
		);
		wp_enqueue_script(
			'monei-admin-script'
		);
	}
}
