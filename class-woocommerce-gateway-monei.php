<?php
/**
 * Installation related functions and actions.
 *
 * @author   MONEI
 * @category Core
 * @package  Woocommerce_Gateway_Monei
 * @version  7.8.0
 */

use Monei\Core\ContainerProvider;
use Monei\Repositories\PaymentMethodsRepository;
use Monei\Services\agent\AgentRoutes;
use Monei\Services\ApiKeyService;
use Monei\Services\BlockSupportService;
use Monei\Services\CustomerService;
use Monei\Services\express\ExpressCheckoutAjaxHandler;
use Monei\Services\express\ExpressCheckoutAssets;
use Monei\Services\webmcp\WebMcpAssets;
use Monei\Services\MoneiApplePayVerificationService;
use Monei\Services\payment\MoneiPaymentServices;
use Monei\Services\payment\TokenSessionId;
use Monei\Services\sdk\MoneiSdkClientFactory;
use Monei\Settings\ConnectHandler;
use Monei\Settings\MoneiSettings;
use Monei\Settings\PaymentMethodNotices;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Woocommerce_Gateway_Monei' ) ) :

	final class Woocommerce_Gateway_Monei {

		/**
		 * Woocommerce_Gateway_Monei version.
		 *
		 * @var string
		 */
		public $version = '7.8.0';

		/**
		 * The single instance of the class.
		 *
		 * @var Woocommerce_Gateway_Monei|null
		 * @since 1.0.0
		 */
		protected static $_instance = null;

		/**
		 * @var bool
		 */
		protected static $_initialized = false;

		/**
		 * Main Woocommerce_Gateway_Monei Instance.
		 *
		 * Ensures only one instance of Woocommerce_Gateway_Monei is loaded or can be loaded.
		 *
		 * @since 1.0.0
		 * @static
		 * @return Woocommerce_Gateway_Monei - Main instance.
		 */
		public static function instance() {
			if ( is_null( self::$_instance ) ) {
				self::$_instance = new self();
				self::$_instance->initalize_plugin();
			}
			return self::$_instance;
		}

		/**
		 * Woocommerce_Gateway_Monei Initializer.
		 */
		public function initalize_plugin() {
			if ( self::$_initialized ) {
				_doing_it_wrong( __FUNCTION__, esc_html__( 'Use Singleton.', 'monei' ), '1.0.0' );
				return;
			}

			self::$_initialized = true;

			// Declare block compatibility
			$this->block_compatiblity();

			add_action( 'plugins_loaded', array( $this, 'continue_init' ), -1 );
		}

		public function block_compatiblity() {
			// Load checkout block class
			add_action(
				'woocommerce_blocks_loaded',
				function () {
					if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
						return;
					}
					$container           = ContainerProvider::getContainer();
					$blockSupportService = $container->get( BlockSupportService::class );
					$blockSupportClasses = $blockSupportService->getBlockSupportClasses();
					add_action(
						'woocommerce_blocks_payment_method_type_registration',
						function ( PaymentMethodRegistry $payment_method_registry ) use ( $blockSupportClasses, $container ) {
							foreach ( $blockSupportClasses as $className ) {
								if ( $container->has( $className ) ) {
									$payment_method_registry->register( $container->get( $className ) );
								}
							}
						}
					);
				}
			);
		}

		/**
		 * Plugin initialization.
		 */
		public function continue_init() {
			if ( ! $this->check_dependencies() ) {
				add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
				return;
			}

			if ( ! $this->get_installed_version() ) {
				add_action( 'admin_notices', array( $this, 'admin_new_install_notice' ) );
			}

			add_action( 'admin_notices', array( $this, 'api_key_rejected_notice' ) );
			add_action( 'admin_notices', array( $this, 'connect_notice' ) );

			$this->define_constants();
			$this->includes();
			$this->init_hooks();

			do_action( 'woocommerce_gateway_monei_loaded' );
		}

		/**
		 * WC_Monei Constants.
		 */
		private function define_constants() {
			$this->define( 'MONEI_GATEWAY_ID', 'monei' );
			$this->define( 'MONEI_VERSION', $this->version );
			$this->define( 'MONEI_SIGNUP', 'https://dashboard.monei.com/?action=signUp' );
			$this->define( 'MONEI_WEB', 'https://monei.com/' );
			$this->define( 'MONEI_REVIEW', 'https://wordpress.org/support/plugin/monei/reviews/?rate=5#new-post' );
			$this->define( 'MONEI_SUPPORT', 'https://support.monei.com/' );
			// MONEI_MAIN_FILE now defined in woocommerce-gateway-monei.php bootstrap file
		}

		/**
		 * Include required core files used in admin and on the frontend.
		 */
		private function includes() {
			$container = ContainerProvider::getContainer();
			include_once 'includes/woocommerce-gateway-monei-core-functions.php';
			include_once 'includes/class-wc-monei-ipn.php';
			include_once 'includes/class-wc-monei-logger.php';
			include_once 'includes/class-wc-monei-payment-method-display.php';

			// Capture listens on order status transitions, which are not an admin
			// event. A shipping plugin, an ERP sync, WP-CLI, cron or the REST API
			// moves an order to Processing exactly like a human does, and while
			// this only loaded for `is_admin()` every one of those took the
			// authorization no further — the money stayed held until it expired,
			// with the order reading as paid and no note saying otherwise.
			include_once 'includes/class-wc-monei-pre-auth.php';

			if ( $this->is_request( 'admin' ) ) {
				// Here and not in MoneiSettings: an admin-post.php request never builds the settings pages.
				// No admin_post_nopriv_ hook: a request without a session is refused before these run.
				$connect_handler = new ConnectHandler();
				add_action( 'admin_post_monei_connect_start', array( $connect_handler, 'start' ) );
				add_action( 'admin_post_monei_connect', array( $connect_handler, 'callback' ) );
				add_action( 'admin_post_monei_disconnect', array( $connect_handler, 'disconnect' ) );

				add_filter(
					'woocommerce_get_settings_pages',
					function ( $settings ) use ( $container ) {
						$settings[] = new MoneiSettings( $container );
						return $settings;
					}
				);
			}

			if ( $this->is_request( 'frontend' ) ) {
				include_once 'includes/class-wc-monei-redirect-hooks.php';
				include_once 'includes/addons/class-wc-monei-addons-redirect-hooks.php';
			}
		}

		/**
		 * Hook into actions and filters.
		 * @since  1.0.0
		 */
		private function init_hooks() {
			add_action( 'init', array( $this, 'init' ), 0 );
			add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ), 0 );
		}

		/**
		 * Prints notice when it is a new install. It will save the current install version on Dismiss.
		 *
		 * @return void
		 */
		function admin_new_install_notice() {
			// The notice concerns the plugin itself, so it is neither shown to nor
			// dismissable by users who cannot administer WooCommerce. Without this the
			// option is a site-wide setting any logged-in user could write.
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			/**
			 * If Dismissed, we save the versions installed.
			 */
			if ( isset( $_GET['monei-hide-new-version'] ) && 'hide-new-version-monei' === sanitize_text_field( wp_unslash( $_GET['monei-hide-new-version'] ) ) ) {
				$nonce = isset( $_GET['_monei_hide_new_version_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_monei_hide_new_version_nonce'] ) ) : '';
				if ( wp_verify_nonce( $nonce, 'monei_hide_new_version_nonce' ) ) {
					update_option( 'hide-new-version-monei-notice', MONEI_VERSION );
				}
				return;
			}
			$container       = ContainerProvider::getContainer();
			$templateManager = $container->get( 'Monei\Templates\TemplateManager' );
			$template        = $templateManager->getTemplate( 'notice-admin-new-install' );
			if ( $template ) {
				$template->render( array() );
			}
		}

		/**
		 * Prints a notice while the last stored answer of MONEI is a rejected API key.
		 *
		 * Not on a page that asks MONEI itself: this notice prints first, and the new answer can say the opposite.
		 *
		 * @return void
		 */
		public function api_key_rejected_notice() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			$container = ContainerProvider::getContainer();
			$notices   = $container->get( PaymentMethodNotices::class );
			if ( $notices->isMethodPageWithAnswer() || $notices->isRefreshRequested() ) {
				return;
			}
			if ( ! $container->get( PaymentMethodsRepository::class )->isKeyRejected() ) {
				return;
			}
			$templateManager = $container->get( 'Monei\Templates\TemplateManager' );
			$template        = $templateManager->getTemplate( 'notice-admin-api-key-rejected' );
			if ( $template ) {
				$template->render( array() );
			}
		}

		/**
		 * Invites a shop that stores a pk_ key to connect. Each admin can dismiss it.
		 *
		 * @return void
		 */
		public function connect_notice() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			if ( isset( $_GET['monei-hide-connect-notice'] ) ) {
				$nonce = isset( $_GET['_monei_hide_connect_notice_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_monei_hide_connect_notice_nonce'] ) ) : '';
				if ( wp_verify_nonce( $nonce, 'monei_hide_connect_notice' ) ) {
					update_user_meta( get_current_user_id(), 'monei_hide_connect_notice', 1 );
				}
				return;
			}
			if ( get_user_meta( get_current_user_id(), 'monei_hide_connect_notice', true ) ) {
				return;
			}
			$has_publishable_key = false;
			foreach ( array( 'monei_test_apikey', 'monei_live_apikey' ) as $option ) {
				$has_publishable_key = $has_publishable_key || 0 === strpos( (string) get_option( $option, '' ), 'pk_' );
			}
			if ( ! $has_publishable_key || null === ConnectHandler::redirect_uri() ) {
				return;
			}
			$template = ContainerProvider::getContainer()->get( 'Monei\Templates\TemplateManager' )->getTemplate( 'notice-admin-connect' );
			if ( $template ) {
				$template->render( array() );
			}
		}

		/**
		 * Prints notice about requirements not met.
		 *
		 * @return void
		 */
		public function dependency_notice() {
			$container       = ContainerProvider::getContainer();
			$templateManager = $container->get( 'Monei\Templates\TemplateManager' );
			$template        = $templateManager->getTemplate( 'notice-admin-dependency' );
			if ( $template ) {
				$template->render( array() );
			}
		}

		/**
		 * Returns true if Woo is activated.
		 *
		 * @return bool
		 */
		public function check_dependencies() {
			if ( ! class_exists( 'WooCommerce' ) ) {
				return false;
			}
			return true;
		}

		/**
		 * Define constant if not already set.
		 *
		 * @param  string $name
		 * @param  string|bool $value
		 */
		private function define( $name, $value ) {
			if ( ! defined( $name ) ) {
				define( $name, $value );
			}
		}

		/**
		 * @param $type
		 *
		 * @return bool
		 */
		private function is_request( $type ) {
			switch ( $type ) {
				case 'admin':
					return is_admin();
				case 'ajax':
					return defined( 'DOING_AJAX' );
				case 'frontend':
					return ( ! is_admin() || defined( 'DOING_AJAX' ) ) && ! defined( 'DOING_CRON' );
			}
			return false;
		}

		/**
		 * Init Woocommerce_Gateway_Monei when WordPress Initialises.
		 */
		public function init() {
			// Before init
			do_action( 'before_woocommerce_gateway_monei_init' );
			//TODO use the container
			$apiKeyService        = new ApiKeyService();
			$sdkClient            = new MoneiSdkClientFactory( $apiKeyService );
			$moneiPaymentServices = new MoneiPaymentServices( $sdkClient );
			new MoneiApplePayVerificationService( $moneiPaymentServices );

			ContainerProvider::getContainer()->get( AgentRoutes::class )->init();

			// The container is lazy: a service nobody resolves never runs its constructor,
			// so its hooks never bind. Express endpoints must exist on every request, so
			// resolve the handler here and register them.
			ContainerProvider::getContainer()->get( ExpressCheckoutAjaxHandler::class )->init();
			ContainerProvider::getContainer()->get( ExpressCheckoutAssets::class )->init();
			ContainerProvider::getContainer()->get( WebMcpAssets::class )->init();
			ContainerProvider::getContainer()->get( PaymentMethodNotices::class )->init();
			// Runs on every request, so a failure must not take down the site.
			try {
				ContainerProvider::getContainer()->get( CustomerService::class )->init();
			} catch ( Throwable $e ) {
				WC_Monei_Logger::logError( '[MONEI Customers] Delete hooks are not bound: ' . $e->getMessage() );
			}

			add_action( 'woocommerce_guest_session_to_user_id', array( TokenSessionId::class, 'remember_guest_session_id' ) );

			$this->load_plugin_textdomain();

			add_filter( 'option_woocommerce_monei_bizum_settings', array( $this, 'monei_settings_by_default' ), 1 );
			add_filter( 'option_woocommerce_monei_paypal_settings', array( $this, 'monei_settings_by_default' ), 1 );
			add_filter( 'option_woocommerce_monei_multibanco_settings', array( $this, 'monei_settings_by_default' ), 1 );
			add_filter( 'option_woocommerce_monei_mbway_settings', array( $this, 'monei_settings_by_default' ), 1 );

			// Init action.
			do_action( 'woocommerce_gateway_monei_init' );
			// CSS is now enqueued by:
			// - Classic checkout: In gateway classes' monei_scripts() methods (monei-classic-checkout.css)
			// - Blocks checkout: In blocks support classes' get_payment_method_script_handles() methods (monei-blocks-checkout.css)
		}


		/**
		 * We have more than a Monei payment provider, we will use by default the main monei set up in case they don't set them up.
		 *
		 * @param $default_params
		 *
		 * @return array
		 */
		public function monei_settings_by_default( $default_params ) {
			$default_params['testmode'] = $this->get_setting_with_default( 'testmode', $default_params );
			$default_params['apikey']   = $this->get_setting_with_default( 'apikey', $default_params );
			$default_params['debug']    = $this->get_setting_with_default( 'debug', $default_params );
			$default_params['orderdo']  = ( empty( $default_params['orderdo'] ) ) ? monei_get_settings( 'orderdo' ) : $default_params['orderdo'];

			return $default_params;
		}

		private function get_setting_with_default( $key, $params ) {
			if ( ! empty( $params[ $key ] ) ) {
				return $params[ $key ];
			}

			$option_value = get_option( "monei_$key" );
			if ( ! empty( $option_value ) ) {
				return $option_value;
			}

			$monei_setting_value = monei_get_settings( $key );
			if ( ! empty( $monei_setting_value ) ) {
				return $monei_setting_value;
			}

			return '';
		}

		/**
		 * Hooks when plugin_loaded
		 */
		public function plugins_loaded() {
			add_filter( 'woocommerce_payment_gateways', array( $this, 'add_gateways' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( MONEI_MAIN_FILE ), array( $this, 'plugin_action_links' ) );
		}

		public function plugin_action_links( $links ) {
			$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=monei_settings' ) ) . '">' . esc_html__( 'Settings', 'monei' ) . '</a>';
			return $links;
		}

		/**
		 * Add Monei Gateways.
		 *
		 * @param $methods
		 *
		 * @return array
		 */
		public function add_gateways( $methods ) {
			$container = ContainerProvider::getContainer();

			$methods[] = $container->get( 'Monei\Gateways\PaymentMethods\WCGatewayMoneiCC' );
			$methods[] = $container->get( 'Monei\Gateways\PaymentMethods\WCGatewayMoneiAppleGoogle' );
			$methods[] = $container->get( 'Monei\Gateways\PaymentMethods\WCGatewayMoneiBizum' );
			$methods[] = $container->get( 'Monei\Gateways\PaymentMethods\WCGatewayMoneiPaypal' );
			$methods[] = $container->get( 'Monei\Gateways\PaymentMethods\WCGatewayMoneiMultibanco' );
			$methods[] = $container->get( 'Monei\Gateways\PaymentMethods\WCGatewayMoneiMBWay' );
			return $methods;
		}

		/**
		 * Load plugin text domain for translations.
		 *
		 * @since 7.8.0
		 */
		private function load_plugin_textdomain() {
			// Use local translations only if they're newer than WordPress.org translations or if WP.org version doesn't exist
			add_filter(
				'load_textdomain_mofile',
				function ( $mofile, $domain ) {
					if ( 'monei' === $domain ) {
						$locale        = determine_locale();
						$custom_mofile = WP_PLUGIN_DIR . '/' . dirname( plugin_basename( MONEI_MAIN_FILE ) ) . '/languages/monei-' . $locale . '.mo';

						if ( file_exists( $custom_mofile ) ) {
							// Use local file if WordPress.org version doesn't exist OR if local is newer
							if ( ! file_exists( $mofile ) || filemtime( $custom_mofile ) > filemtime( $mofile ) ) {
								return $custom_mofile;
							}
						}
					}
					return $mofile;
				},
				10,
				2
			);

			load_plugin_textdomain( 'monei', false, dirname( plugin_basename( MONEI_MAIN_FILE ) ) . '/languages/' );
		}

		/**
		 * Get installed version. For retro compat we keep "hide-new-version-monei-notice"
		 *
		 * @return false|string
		 */
		private function get_installed_version() {
			return get_option( 'hide-new-version-monei-notice' );
		}

		/**
		 * Get IPN url.
		 *
		 * @return string
		 */
		public function get_ipn_url() {
			return WC()->api_request_url( 'monei_ipn' );
		}

		/**
		 * Get the plugin url.
		 * @return string
		 */
		public function plugin_url() {
			return untrailingslashit( plugins_url( '/', __FILE__ ) );
		}

		/**
		 * Get the plugin path.
		 * @return string
		 */
		public function plugin_path() {
			return untrailingslashit( plugin_dir_path( __FILE__ ) );
		}

		/**
		 * Get the template path.
		 *
		 * @return string
		 */
		public function template_path() {
			return apply_filters( 'woocommerce_gateway_monei_template', 'woocommerce-gateway-monei/' );
		}

		/**
		 * Get Image URL.
		 *
		 * @param string $image
		 *
		 * @return string
		 */
		public function image_url( $image = '' ) {
			return $this->plugin_url() . '/public/images/' . $image;
		}

		/**
		 * Get Ajax URL.
		 * @return string
		 */
		public function ajax_url() {
			return admin_url( 'admin-ajax.php', 'relative' );
		}
	}

endif;
