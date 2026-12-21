# MONEI Payments for WooCommerce

Tags: woocommerce, credit card, payment gateway, payments, ecommerce
Contributors: monei, furi3r
Requires at least: 5.3
Tested up to: 7.2
Stable tag: 7.6.1
Requires PHP: 8.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
WC requires at least: 3.0
WC tested up to: 11.3

Accept Card, Apple Pay, Google Pay, Bizum, PayPal and many more payment methods in your WooCommerce store using MONEI payment gateway.

## Description

### ACCEPT ONLINE PAYMENTS WITH MONEI

MONEI is an e-commerce payment gateway for WooCommerce (and other e-commerce platforms).

Its payment gateway is the choice of many Spain and Andorra based e-commerce businesses. Use MONEI's technology to accept and manage all major and alternative payment methods in a single platform.

MONEI is dedicated to helping you simplify your digital payments so you can focus on growing your online business.

### PAYMENT METHODS

Use MONEI's payment gateway to accept debit and credit card payments from customers worldwide in 230+ currencies.

Let shoppers pay from the convenience of their smartphone with digital wallets like Apple Pay, Google Pay, and PayPal. And accept local payment methods such as Bizum (Spain) and SEPA Direct Debit (EU).

Offering customers [many payment methods](https://monei.com/es/online-payment-methods/) leads to an increase in sales and customer satisfaction. 🚀

### WHY TO USE MONEI'S PAYMENT PLUGIN FOR WOOCOMMERCE

MONEI's serverless architecture allows you to scale and process a high volume of transactions. Its dynamic pricing model means as you sell more your transaction fees decrease. Once you're an approved merchant, enjoy 1-day payment settlements.

Payment security is crucial. MONEI is PCI DSS compliant, 3D Secure, and uses payment tokenization to make sure sensitive payment information is never compromised.

Connect your custom domain to MONEI and customize the appearance of your checkout page to build trust and brand awareness.

With MONEI's payment gateway for e-commerce, get real-time sales analytics via your customer dashboard.

Please go to the 👉 [signup page](https://dashboard.monei.com/?action=signUp) 👈 to create a new MONEI account. Contact support@monei.com if you have any questions or feedback about this plugin.

### PAYMENT GATEWAY FEATURES

-   Merchant support for all available MONEI payment methods
-   Accept and manage all major and alternative payment methods in a single platform
-   Quickly and easily integrate with your WooCommerce website using MONEI's API
-   Connect your custom domain to MONEI and customize the appearance of your checkout page
-   Scale and process a high volume of transactions
-   Dynamic pricing model — as you sell more your transaction fees decrease
-   Verified merchants enjoy 1-day payment settlements
-   PCI-DSS compliant
-   Self-hosted flexible input fields
-   Supports 3D Secure and 3D Secure exemptions
-   Tokenization for deep integration of recurring billing + usage-based charges
-   Subscriptions support for various payment methods via WooCommerce Subscriptions
-   13 languages available with auto-detection based on browser language
-   Capture pre-authorized payments and process refunds within your WooCommerce admin Dashboard
-   Notifications via email or SMS for customer information and monitoring your store
-   Get real-time sales analytics via your customer dashboard

### GETTING STARTED WITH MONEI

1. How do I open my MONEI account so I can plug in with WooCommerce?
   Learn how to [get started with MONEI here ››](https://support.monei.com/hc/en-us/articles/360017801677-Get-started-with-MONEI)
2. What countries does MONEI support?
   Currently, MONEI is available in Spain and Andorra, but our global expansion is happening fast. [Join our newsletter here](https://client.moonmail.io/ac8e391c-8cfb-46e3-aed9-e7a84d0fd830/forms/6bafcdbf-442a-4e3b-874f-7e2ed30ee001) to get notified once we support your country!
3. I have different questions about this plugin.
   Please contact support@monei.com with your MONEI ID. Describe your problem in detail and include screenshots when necessary.

## Installation

-   Go to wp-admin > Plugins
-   Click Add new
-   Search for MONEI
-   Press Install
-   Press Activate now
-   Go to WooCommerce > Settings > MONEI Settings
-   Click "Connect with MONEI", sign in to MONEI and approve the connection. The shop gets its own API keys for Test and Live mode. You never copy a key.
-   Select the API Key Mode (Test or Live) and save.

To disconnect, click "Disconnect" on the same page. The keys stay active until you revoke them in [MONEI Dashboard > Settings > API Access](https://dashboard.monei.com/settings/api).

### Enter API keys manually

Connect with MONEI needs a shop on a public HTTPS address. On other shops, or if you prefer, enter the keys yourself:

-   Go to [MONEI Dashboard > Settings > API Access](https://dashboard.monei.com/settings/api)
-   Click on "Create API Key"
-   In WooCommerce > Settings > MONEI Settings, add your Account ID and API Key. If the page shows "Connect with MONEI", click "Enter API keys manually" first.

### Use of 3rd Party Services

This plugin is using [MONEI API](https://docs.monei.com/api/) to process payments as well as
[MONEI UI Components](https://docs.monei.com/docs/monei-js/overview/) to securely collect sensitive payment information during checkout.
"Connect with MONEI" uses the MONEI authorization service (https://oauth.monei.com) to create the shop's API keys after you approve the connection.

By using this plugin you agree with MONEI [Terms of Service](https://monei.com/legal-notice/) and [Privacy Policy](https://monei.com/privacy-policy/)

## Frequently Asked Questions

### Which product feed URL do I give to OpenAI?

Use the feed URL that WooCommerce > Settings > MONEI Settings shows. It ends with `.jsonl.gz`. The old URL `?wc-api=monei_agent_feed` still works, but it is deprecated. Agent sales support EUR, USD, GBP, CHF, SEK, DKK and PLN.

## Screenshots

1. Apple Pay, Bizum, PayPal, credit Card
2. Google Pay, Bizum, PayPal, credit Card

## Changelog

### v7.6.1 - 2026-12-21

-   test: e2e check of agent feed price and sale_price tax basis ([696a1bd](https://github.com/MONEI/MONEI-WooCommerce/commit/696a1bd))
-   test: fake payment_complete as WooCommerce, scan only the redirect path ([81d5a63](https://github.com/MONEI/MONEI-WooCommerce/commit/81d5a63))
-   test: payment_complete gets the MONEI payment ID ([1fc00aa](https://github.com/MONEI/MONEI-WooCommerce/commit/1fc00aa))
-   test(agent): a refusal after the rebuild keeps the lines check for a late earlier success ([cf337a5](https://github.com/MONEI/MONEI-WooCommerce/commit/cf337a5))
-   test(agent): attempt table uniqueness on real MySQL; wp-cli CI job ([848d027](https://github.com/MONEI/MONEI-WooCommerce/commit/848d027))
-   test(agent): check the cancelled earlier authorization through the IPN ([917661a](https://github.com/MONEI/MONEI-WooCommerce/commit/917661a))
-   test(agent): earlier-attempt success, lines fingerprint and replay orderPaid ([77c9595](https://github.com/MONEI/MONEI-WooCommerce/commit/77c9595))
-   test(agent): hold on an attempt mismatch; assert the v1.2 example answers ([1db5d1e](https://github.com/MONEI/MONEI-WooCommerce/commit/1db5d1e))
-   test(agent): pin the feed hook at priority 0; reset wp_rewrite per test ([bb36ea1](https://github.com/MONEI/MONEI-WooCommerce/commit/bb36ea1))
-   test(agent): replay a stored JPY or JOD attempt; allow-list the v1.2 currencies ([0120faf](https://github.com/MONEI/MONEI-WooCommerce/commit/0120faf))
-   test(agent): the feed check also serves the bare path and keeps wp-cli errors ([64fcdc3](https://github.com/MONEI/MONEI-WooCommerce/commit/64fcdc3))
-   test(agent): the feed check keeps existing agent options when it refuses to run ([5bac659](https://github.com/MONEI/MONEI-WooCommerce/commit/5bac659))
-   test(agent): the gateway switch check restores its options when the dispatch process fails ([edbecd8](https://github.com/MONEI/MONEI-WooCommerce/commit/edbecd8))
-   test(agent): the gateway switch check sends signed agent orders through the route ([521d233](https://github.com/MONEI/MONEI-WooCommerce/commit/521d233))
-   test(agent): type the no-payment outcome ([e626475](https://github.com/MONEI/MONEI-WooCommerce/commit/e626475))
-   test(agent): wp-cli checks of the gateway switch and the feed URLs ([20aad8b](https://github.com/MONEI/MONEI-WooCommerce/commit/20aad8b))
-   fix: address review findings for agent feed ([6c3e66d](https://github.com/MONEI/MONEI-WooCommerce/commit/6c3e66d))
-   fix: format agent feed prices from the charged minor units ([6202791](https://github.com/MONEI/MONEI-WooCommerce/commit/6202791))
-   fix: pass the MONEI payment ID to payment_complete, test up to WordPress 7.2 ([c5d061c](https://github.com/MONEI/MONEI-WooCommerce/commit/c5d061c))
-   fix: round agent feed prices to currency decimals before comparing ([d132934](https://github.com/MONEI/MONEI-WooCommerce/commit/d132934))
-   fix(agent): a blocked retry past the deadline keeps its blocked attempt ([9daf0c8](https://github.com/MONEI/MONEI-WooCommerce/commit/9daf0c8))
-   fix(agent): a blocked retry whose deadline passes after its reservation stays blocked ([0ea417e](https://github.com/MONEI/MONEI-WooCommerce/commit/0ea417e))
-   fix(agent): a first attempt after its deadline records that it sent no create ([1d5b58a](https://github.com/MONEI/MONEI-WooCommerce/commit/1d5b58a))
-   fix(agent): answer earlier-attempt and local refusals before the deadline ([7536244](https://github.com/MONEI/MONEI-WooCommerce/commit/7536244))
-   fix(agent): decide an agent payment callback in one AgentOrder method ([38054cd](https://github.com/MONEI/MONEI-WooCommerce/commit/38054cd))
-   fix(agent): hold the order when a payment differs from its attempt ([88fb900](https://github.com/MONEI/MONEI-WooCommerce/commit/88fb900))
-   fix(agent): keep the feed body clean behind a fixed buffer; drop no-cache headers ([2207f64](https://github.com/MONEI/MONEI-WooCommerce/commit/2207f64))
-   fix(agent): record a deadline that passes during the order rebuild as an attempt that sent no create ([5236526](https://github.com/MONEI/MONEI-WooCommerce/commit/5236526))
-   fix(agent): skip attempts that sent no create, keep a paid-out winner, refuse a JPY or JOD shop ([1cdae07](https://github.com/MONEI/MONEI-WooCommerce/commit/1cdae07))
-   fix(agent): skip every earlier attempt with no payment ([efef9dc](https://github.com/MONEI/MONEI-WooCommerce/commit/efef9dc))
-   fix(agent): the feed answers 503 when an output buffer it cannot remove stays ([c8d72d5](https://github.com/MONEI/MONEI-WooCommerce/commit/c8d72d5))
-   docs: agent shop contract v1.2 (copy of MONEI/common fb4364dee) ([0c6b192](https://github.com/MONEI/MONEI-WooCommerce/commit/0c6b192))
-   docs(agent): agent checkout notes, wp-cli checks and the feed URL FAQ ([01bbc51](https://github.com/MONEI/MONEI-WooCommerce/commit/01bbc51))
-   docs(agent): copy contract v1.2.1 ([9086e62](https://github.com/MONEI/MONEI-WooCommerce/commit/9086e62))
-   docs(agent): list all four wp-cli checks; one list style in the CI workflows ([4ef78c7](https://github.com/MONEI/MONEI-WooCommerce/commit/4ef78c7))
-   docs(agent): name handle_callback and the feed check's .htaccess ([8edb8d9](https://github.com/MONEI/MONEI-WooCommerce/commit/8edb8d9))
-   style(agent): put the wc-api buffer comment on the buffer loop ([b502134](https://github.com/MONEI/MONEI-WooCommerce/commit/b502134))
-   refactor(agent): AgentOrder writes the callback note and review hold; the IPN only applies status ([f2cb8ca](https://github.com/MONEI/MONEI-WooCommerce/commit/f2cb8ca))
-   refactor(agent): one create_failed builder, a notSent constant and the success check reused ([8ee2478](https://github.com/MONEI/MONEI-WooCommerce/commit/8ee2478))
-   build(lint): analyze AgentContractTest.php with its fixture in the pre-commit hook ([2df5945](https://github.com/MONEI/MONEI-WooCommerce/commit/2df5945))
-   feat: send regular price as price and sale as sale_price in agent feed ([1f64248](https://github.com/MONEI/MONEI-WooCommerce/commit/1f64248))
-   feat: send seller page, privacy policy and terms URLs in agent feed ([920320b](https://github.com/MONEI/MONEI-WooCommerce/commit/920320b))
-   feat(agent): contract v1.2 create_failed, order_cancelled, method_unavailable and closed attempts ([f008011](https://github.com/MONEI/MONEI-WooCommerce/commit/f008011))
-   feat(agent): pay an earlier attempt's success when its lines match; replay orderPaid ([7d56528](https://github.com/MONEI/MONEI-WooCommerce/commit/7d56528))
-   feat(agent): serve the feed gzipped at monei-agent-feed.jsonl.gz ([83c2fc4](https://github.com/MONEI/MONEI-WooCommerce/commit/83c2fc4))

### v7.6.0 - 2026-12-16

-   feat: add MONEI agent checkout for WooCommerce (#147) ([755f548](https://github.com/MONEI/MONEI-WooCommerce/commit/755f548)), closes [#147](https://github.com/MONEI/MONEI-WooCommerce/issues/147)

### v7.5.4 - 2026-12-01

-   fix: pass WordPress Plugin Check and run it in CI (#146) ([2b75837](https://github.com/MONEI/MONEI-WooCommerce/commit/2b75837)), closes [#146](https://github.com/MONEI/MONEI-WooCommerce/issues/146)

### v7.5.3 - 2026-11-30

-   fix: drop php-di so an old global psr/container cannot crash the plugin (#145) ([c09b839](https://github.com/MONEI/MONEI-WooCommerce/commit/c09b839)), closes [#145](https://github.com/MONEI/MONEI-WooCommerce/issues/145)
-   docs: format README and CHANGELOG after the 7.5.2 release (#144) ([59a8c66](https://github.com/MONEI/MONEI-WooCommerce/commit/59a8c66)), closes [#144](https://github.com/MONEI/MONEI-WooCommerce/issues/144)

### v7.5.2 - 2026-11-27

-   fix(deps): update monei-php-sdk to 2.18.3 for Connect on MONEI's demo store (#143) ([d323dff](https://github.com/MONEI/MONEI-WooCommerce/commit/d323dff)), closes [#143](https://github.com/MONEI/MONEI-WooCommerce/issues/143)
-   test(ipn): mixed shop callbacks and the IPN status pass-through (#142) ([86df10c](https://github.com/MONEI/MONEI-WooCommerce/commit/86df10c)), closes [#142](https://github.com/MONEI/MONEI-WooCommerce/issues/142)

### v7.5.1 - 2026-11-25

-   fix(ipn): refuse a signed callback of the other mode (#141) ([482397b](https://github.com/MONEI/MONEI-WooCommerce/commit/482397b)), closes [#141](https://github.com/MONEI/MONEI-WooCommerce/issues/141)

### v7.5.0 - 2026-11-25

-   feat: connect with MONEI (#140) ([39d84cc](https://github.com/MONEI/MONEI-WooCommerce/commit/39d84cc)), closes [#140](https://github.com/MONEI/MONEI-WooCommerce/issues/140)
-   fix: cap the shopper-posted values in the express refusal log ([54f72b7](https://github.com/MONEI/MONEI-WooCommerce/commit/54f72b7))
-   fix: log every refused express checkout order ([1fab155](https://github.com/MONEI/MONEI-WooCommerce/commit/1fab155))
-   fix: pin the express refusal log to ERROR and log the fallback message ([b303b08](https://github.com/MONEI/MONEI-WooCommerce/commit/b303b08))

### v7.4.2 - 2026-11-07

-   fix: checkout page express fills a full billing address and uses the wallet's shipping pick (#138) ([81fd4a5](https://github.com/MONEI/MONEI-WooCommerce/commit/81fd4a5)), closes [#138](https://github.com/MONEI/MONEI-WooCommerce/issues/138)

### v7.4.1 - 2026-11-07

-   fix: give express orders a full billing address when PayPal returns only a country (#136) ([c740681](https://github.com/MONEI/MONEI-WooCommerce/commit/c740681)), closes [#136](https://github.com/MONEI/MONEI-WooCommerce/issues/136)
-   chore(release): regenerate the readme in the release commit so WordPress.org gets the new changelog ([982bde6](https://github.com/MONEI/MONEI-WooCommerce/commit/982bde6)), closes [#137](https://github.com/MONEI/MONEI-WooCommerce/issues/137)
-   docs: regenerate readme changelog for 7.4.0 ([11d5727](https://github.com/MONEI/MONEI-WooCommerce/commit/11d5727))

### v7.4.0 - 2026-11-07

-   fix: send the guest session ID when the buyer creates an account at checkout (#135) ([b77e85a](https://github.com/MONEI/MONEI-WooCommerce/commit/b77e85a)), closes [#135](https://github.com/MONEI/MONEI-WooCommerce/issues/135)
-   fix: stop shoppers paying with another user's saved card (#132) ([72fde93](https://github.com/MONEI/MONEI-WooCommerce/commit/72fde93)), closes [#132](https://github.com/MONEI/MONEI-WooCommerce/issues/132)
-   test(e2e): cover MONEI customers and unbreak the PayPal express spec (#134) ([b0ddfa0](https://github.com/MONEI/MONEI-WooCommerce/commit/b0ddfa0)), closes [#134](https://github.com/MONEI/MONEI-WooCommerce/issues/134)
-   feat: link payments to MONEI customers and delete them with the WordPress user (#133) ([feeb9ca](https://github.com/MONEI/MONEI-WooCommerce/commit/feeb9ca)), closes [#133](https://github.com/MONEI/MONEI-WooCommerce/issues/133)
-   docs: regenerate readme changelog for 7.3.7 ([2c1c556](https://github.com/MONEI/MONEI-WooCommerce/commit/2c1c556))
