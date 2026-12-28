<?php

use Monei\Core\Container;
use Monei\Features\Subscriptions\SubscriptionService;
use Monei\Features\Subscriptions\WooCommerceSubscriptionsHandler;
use Monei\Features\Subscriptions\YithSubscriptionPluginHandler;
use Monei\Gateways\Blocks\MoneiAppleGoogleBlocksSupport;
use Monei\Gateways\Blocks\MoneiBizumBlocksSupport;
use Monei\Gateways\Blocks\MoneiCCBlocksSupport;
use Monei\Gateways\Blocks\MoneiMBWayBlocksSupport;
use Monei\Gateways\Blocks\MoneiMultibancoBlocksSupport;
use Monei\Gateways\Blocks\MoneiPaypalBlocksSupport;
use Monei\Gateways\PaymentMethods\WCGatewayMoneiAppleGoogle;
use Monei\Gateways\PaymentMethods\WCGatewayMoneiBizum;
use Monei\Gateways\PaymentMethods\WCGatewayMoneiCC;
use Monei\Gateways\PaymentMethods\WCGatewayMoneiMBWay;
use Monei\Gateways\PaymentMethods\WCGatewayMoneiMultibanco;
use Monei\Gateways\PaymentMethods\WCGatewayMoneiPaypal;
use Monei\Helpers\CardBrandHelper;
use Monei\Repositories\PaymentMethodsRepository;
use Monei\Services\agent\AgentAttempts;
use Monei\Services\agent\AgentCatalog;
use Monei\Services\agent\AgentFeed;
use Monei\Services\agent\AgentLock;
use Monei\Services\agent\AgentOrder;
use Monei\Services\agent\AgentRegistration;
use Monei\Services\agent\AgentRoutes;
use Monei\Services\agent\AgentSignature;
use Monei\Services\ApiKeyService;
use Monei\Services\BlockSupportService;
use Monei\Services\CustomerService;
use Monei\Services\express\ExpressCartBackup;
use Monei\Services\express\ExpressCheckoutAjaxHandler;
use Monei\Services\express\ExpressCheckoutAssets;
use Monei\Services\MoneiApplePayVerificationService;
use Monei\Services\MoneiStatusCodeHandler;
use Monei\Services\payment\MoneiPaymentServices;
use Monei\Services\PaymentMethodFormatter;
use Monei\Services\PaymentMethodsService;
use Monei\Services\sdk\MoneiSdkClientFactory;
use Monei\Services\webmcp\WebMcpAssets;
use Monei\Services\WpOptionStore;
use Monei\Settings\PaymentMethodNotices;
use Monei\Templates\NoticeAdminDependency;
use Monei\Templates\NoticeAdminNewInstall;
use Monei\Templates\NoticeApiKeyRejected;
use Monei\Templates\ConnectResult;
use Monei\Templates\NoticeConnect;
use Monei\Templates\NoticeGatewayNotAvailable;
use Monei\Templates\NoticeGatewayNotAvailableApi;
use Monei\Templates\NoticeGatewayNotEnabledMonei;
use Monei\Templates\SettingsHeader;
use Monei\Templates\TemplateManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// ========== TEMPLATES ==========
	NoticeAdminNewInstall::class            => fn() => new NoticeAdminNewInstall(),
	NoticeApiKeyRejected::class             => fn() => new NoticeApiKeyRejected(),
	NoticeConnect::class                    => fn() => new NoticeConnect(),
	ConnectResult::class                    => fn() => new ConnectResult(),
	SettingsHeader::class                   => fn() => new SettingsHeader(),
	NoticeAdminDependency::class            => fn() => new NoticeAdminDependency(),
	NoticeGatewayNotAvailable::class        => fn() => new NoticeGatewayNotAvailable(),
	NoticeGatewayNotAvailableApi::class     => fn() => new NoticeGatewayNotAvailableApi(),
	NoticeGatewayNotEnabledMonei::class     => fn() => new NoticeGatewayNotEnabledMonei(),

	// array of [ 'short-template-name' => <template-class-instance> ]
	TemplateManager::class                  => fn( Container $c ) => new TemplateManager(
		array(
			'notice-admin-new-install'               => $c->get( NoticeAdminNewInstall::class ),
			'notice-admin-api-key-rejected'          => $c->get( NoticeApiKeyRejected::class ),
			'notice-admin-connect'                   => $c->get( NoticeConnect::class ),
			'connect-result'                         => $c->get( ConnectResult::class ),
			'monei-settings-header'                  => $c->get( SettingsHeader::class ),
			'notice-admin-dependency'                => $c->get( NoticeAdminDependency::class ),
			'notice-admin-gateway-not-available'     => $c->get( NoticeGatewayNotAvailable::class ),
			'notice-admin-gateway-not-available-api' => $c->get( NoticeGatewayNotAvailableApi::class ),
			'notice-admin-gateway-not-enabled-monei' => $c->get( NoticeGatewayNotEnabledMonei::class ),
		)
	),

	// ========== SERVICES ==========
	ApiKeyService::class                    => fn() => new ApiKeyService(),
	MoneiSdkClientFactory::class            => fn( Container $c ) => new MoneiSdkClientFactory( $c->get( ApiKeyService::class ) ),
	CustomerService::class                  => fn( Container $c ) => new CustomerService(
		$c->get( MoneiSdkClientFactory::class ),
		$c->get( ApiKeyService::class )
	),
	PaymentMethodsRepository::class         => fn( Container $c ) => new PaymentMethodsRepository(
		fn() => $c->get( ApiKeyService::class )->get_api_key(),
		fn(
			#[SensitiveParameter]
			string $api_key
		) => $c->get( MoneiSdkClientFactory::class )->client_for_key( $api_key )->paymentMethods
	),
	PaymentMethodsService::class            => fn( Container $c ) => new PaymentMethodsService( $c->get( PaymentMethodsRepository::class ) ),
	CardBrandHelper::class                  => fn( Container $c ) => new CardBrandHelper( $c->get( PaymentMethodsService::class ) ),
	MoneiPaymentServices::class             => fn( Container $c ) => new MoneiPaymentServices( $c->get( MoneiSdkClientFactory::class ) ),
	MoneiStatusCodeHandler::class           => fn() => new MoneiStatusCodeHandler(),
	PaymentMethodFormatter::class           => fn() => new PaymentMethodFormatter(),
	PaymentMethodNotices::class             => fn( Container $c ) => new PaymentMethodNotices(
		$c->get( PaymentMethodFormatter::class ),
		$c->get( PaymentMethodsRepository::class ),
		$c->get( ApiKeyService::class )
	),
	BlockSupportService::class              => fn() => new BlockSupportService( dirname( __DIR__ ) . '/Gateways/Blocks', 'Monei\\Gateways\\Blocks\\' ),
	MoneiApplePayVerificationService::class => fn( Container $c ) => new MoneiApplePayVerificationService( $c->get( MoneiPaymentServices::class ) ),
	ExpressCartBackup::class                => fn() => new ExpressCartBackup(),
	ExpressCheckoutAjaxHandler::class       => fn( Container $c ) => new ExpressCheckoutAjaxHandler( $c->get( ExpressCartBackup::class ) ),
	ExpressCheckoutAssets::class            => fn() => new ExpressCheckoutAssets(),
	WebMcpAssets::class                     => fn( Container $c ) => new WebMcpAssets( $c->get( ApiKeyService::class ) ),
	WooCommerceSubscriptionsHandler::class  => fn( Container $c ) => new WooCommerceSubscriptionsHandler( $c->get( MoneiSdkClientFactory::class ) ),
	YithSubscriptionPluginHandler::class    => fn( Container $c ) => new YithSubscriptionPluginHandler( $c->get( MoneiSdkClientFactory::class ) ),
	SubscriptionService::class              => fn( Container $c ) => new SubscriptionService(
		$c->get( WooCommerceSubscriptionsHandler::class ),
		$c->get( YithSubscriptionPluginHandler::class )
	),

	AgentLock::class                        => fn() => new AgentLock( $GLOBALS['wpdb'] ),
	AgentRegistration::class                => fn( Container $c ) => new AgentRegistration(
		new WpOptionStore(),
		array( AgentRegistration::class, 'wordpress_request' ),
		'home_url',
		function () {
			if ( ! wp_next_scheduled( AgentRegistration::RETRY_HOOK ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, AgentRegistration::RETRY_HOOK );
			}
		},
		$c->get( AgentLock::class )
	),
	AgentSignature::class                   => fn( Container $c ) => new AgentSignature( $c->get( AgentRegistration::class ), 'time' ),
	AgentCatalog::class                     => fn() => new AgentCatalog(),
	AgentAttempts::class                    => fn( Container $c ) => new AgentAttempts( $GLOBALS['wpdb'], $c->get( AgentLock::class ) ),
	AgentOrder::class                       => fn( Container $c ) => new AgentOrder(
		$c->get( AgentAttempts::class ),
		$c->get( AgentCatalog::class ),
		$c->get( MoneiPaymentServices::class ),
		'time'
	),
	AgentFeed::class                        => fn( Container $c ) => new AgentFeed( $c->get( AgentCatalog::class ), $c->get( AgentLock::class ) ),
	AgentRoutes::class                      => fn( Container $c ) => new AgentRoutes(
		$c->get( AgentRegistration::class ),
		$c->get( AgentSignature::class ),
		$c->get( AgentCatalog::class ),
		$c->get( AgentOrder::class ),
		$c->get( AgentFeed::class )
	),

	// ========== GATEWAYS ==========
	WCGatewayMoneiAppleGoogle::class        => fn( Container $c ) => new WCGatewayMoneiAppleGoogle(
		$c->get( PaymentMethodsService::class ),
		$c->get( TemplateManager::class ),
		$c->get( ApiKeyService::class ),
		$c->get( MoneiPaymentServices::class ),
		$c->get( MoneiStatusCodeHandler::class ),
		$c->get( SubscriptionService::class )
	),
	WCGatewayMoneiBizum::class              => fn( Container $c ) => new WCGatewayMoneiBizum(
		$c->get( PaymentMethodsService::class ),
		$c->get( TemplateManager::class ),
		$c->get( ApiKeyService::class ),
		$c->get( MoneiPaymentServices::class ),
		$c->get( MoneiStatusCodeHandler::class )
	),
	WCGatewayMoneiCC::class                 => fn( Container $c ) => new WCGatewayMoneiCC(
		$c->get( PaymentMethodsService::class ),
		$c->get( TemplateManager::class ),
		$c->get( ApiKeyService::class ),
		$c->get( MoneiPaymentServices::class ),
		$c->get( MoneiStatusCodeHandler::class ),
		$c->get( SubscriptionService::class ),
		$c->get( CardBrandHelper::class )
	),
	WCGatewayMoneiMBWay::class              => fn( Container $c ) => new WCGatewayMoneiMBWay(
		$c->get( PaymentMethodsService::class ),
		$c->get( TemplateManager::class ),
		$c->get( ApiKeyService::class ),
		$c->get( MoneiPaymentServices::class ),
		$c->get( MoneiStatusCodeHandler::class )
	),
	WCGatewayMoneiMultibanco::class         => fn( Container $c ) => new WCGatewayMoneiMultibanco(
		$c->get( PaymentMethodsService::class ),
		$c->get( TemplateManager::class ),
		$c->get( ApiKeyService::class ),
		$c->get( MoneiPaymentServices::class ),
		$c->get( MoneiStatusCodeHandler::class )
	),
	WCGatewayMoneiPaypal::class             => fn( Container $c ) => new WCGatewayMoneiPaypal(
		$c->get( PaymentMethodsService::class ),
		$c->get( TemplateManager::class ),
		$c->get( ApiKeyService::class ),
		$c->get( MoneiPaymentServices::class ),
		$c->get( MoneiStatusCodeHandler::class )
	),

	// ========== BLOCKS ==========
	MoneiAppleGoogleBlocksSupport::class    => fn( Container $c ) => new MoneiAppleGoogleBlocksSupport( $c->get( WCGatewayMoneiAppleGoogle::class ) ),
	MoneiBizumBlocksSupport::class          => fn( Container $c ) => new MoneiBizumBlocksSupport(
		$c->get( WCGatewayMoneiBizum::class ),
		$c->get( SubscriptionService::class )
	),
	MoneiCCBlocksSupport::class             => fn( Container $c ) => new MoneiCCBlocksSupport(
		$c->get( WCGatewayMoneiCC::class ),
		$c->get( CardBrandHelper::class )
	),
	MoneiMBWayBlocksSupport::class          => fn( Container $c ) => new MoneiMBWayBlocksSupport( $c->get( WCGatewayMoneiMBWay::class ) ),
	MoneiMultibancoBlocksSupport::class     => fn( Container $c ) => new MoneiMultibancoBlocksSupport( $c->get( WCGatewayMoneiMultibanco::class ) ),
	MoneiPaypalBlocksSupport::class         => fn( Container $c ) => new MoneiPaypalBlocksSupport( $c->get( WCGatewayMoneiPaypal::class ) ),
);
