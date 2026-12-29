# Changelog

## <small>7.8.3 (2026-12-29)</small>

-   fix: show the real result of a subscription renewal in its order ([a87e684](https://github.com/MONEI/MONEI-WooCommerce/commit/a87e684)), closes [#175](https://github.com/MONEI/MONEI-WooCommerce/issues/175)
-   fix: do not reopen a paid order after the merchant cancelled or refunded it ([a87e684](https://github.com/MONEI/MONEI-WooCommerce/commit/a87e684)), closes [#175](https://github.com/MONEI/MONEI-WooCommerce/issues/175)

## <small>7.8.2 (2026-12-29)</small>

-   fix: express checkout with Apple Pay and Google Pay for YITH subscriptions (#170) ([19fde7c](https://github.com/MONEI/MONEI-WooCommerce/commit/19fde7c)), closes [#170](https://github.com/MONEI/MONEI-WooCommerce/issues/170)
-   fix: settle a paid order when MONEI sends a value that the SDK does not know (#174) ([7e1411a](https://github.com/MONEI/MONEI-WooCommerce/commit/7e1411a)), closes [#174](https://github.com/MONEI/MONEI-WooCommerce/issues/174)
-   fix: ship the translations in the package and complete them (#172) ([8a44eb1](https://github.com/MONEI/MONEI-WooCommerce/commit/8a44eb1)), closes [#172](https://github.com/MONEI/MONEI-WooCommerce/issues/172)
-   chore: update monei-php-sdk to 2.21.3 and format only the staged PHP files (#171) ([4cdc035](https://github.com/MONEI/MONEI-WooCommerce/commit/4cdc035)), closes [#171](https://github.com/MONEI/MONEI-WooCommerce/issues/171)

## <small>7.8.1 (2026-12-29)</small>

-   fix: YITH subscription renewals with ALTERNATE_WP_CRON (#168) ([84e7b6f](https://github.com/MONEI/MONEI-WooCommerce/commit/84e7b6f)), closes [#168](https://github.com/MONEI/MONEI-WooCommerce/issues/168)

## 7.8.0 (2026-12-29)

-   chore: align comments with the API key format check ([cb76456](https://github.com/MONEI/MONEI-WooCommerce/commit/cb76456))
-   docs: describe the stored payment methods and the refresh button ([d1f1f0e](https://github.com/MONEI/MONEI-WooCommerce/commit/d1f1f0e))
-   test: check the stored payment methods in a real WooCommerce ([d36aa2f](https://github.com/MONEI/MONEI-WooCommerce/commit/d36aa2f))
-   fix: check the API key format before a request to MONEI ([1bfa047](https://github.com/MONEI/MONEI-WooCommerce/commit/1bfa047))
-   fix: do not ask MONEI for the payment methods on pages that do not show them ([dbd42d5](https://github.com/MONEI/MONEI-WooCommerce/commit/dbd42d5))
-   fix: store the MONEI payment methods for each API key ([f0b7771](https://github.com/MONEI/MONEI-WooCommerce/commit/f0b7771))
-   feat: add a button that asks MONEI for the payment methods ([b77bfb1](https://github.com/MONEI/MONEI-WooCommerce/commit/b77bfb1))
-   feat: tell the merchant which payment methods are not on in MONEI ([d215c61](https://github.com/MONEI/MONEI-WooCommerce/commit/d215c61))

## <small>7.7.3 (2026-12-28)</small>

-   fix: cache the payment methods for five minutes, in an option (#164) ([0405678](https://github.com/MONEI/MONEI-WooCommerce/commit/0405678)), closes [#164](https://github.com/MONEI/MONEI-WooCommerce/issues/164)
-   fix: show the card form's own error in the Blocks checkout notice (#163) ([01bc930](https://github.com/MONEI/MONEI-WooCommerce/commit/01bc930)), closes [#163](https://github.com/MONEI/MONEI-WooCommerce/issues/163)

## <small>7.7.2 (2026-12-23)</small>

-   fix(deps): update monei-php-sdk to 2.21.1 for the HTTP timeout (#161) ([c45d27e](https://github.com/MONEI/MONEI-WooCommerce/commit/c45d27e)), closes [#161](https://github.com/MONEI/MONEI-WooCommerce/issues/161)

## <small>7.7.1 (2026-12-23)</small>

-   fix: tell the Blocks checkout when the card form refuses the order (#159) ([fe51548](https://github.com/MONEI/MONEI-WooCommerce/commit/fe51548)), closes [#159](https://github.com/MONEI/MONEI-WooCommerce/issues/159)
-   test: run the WebMCP checkout specs in CI (#158) ([f2d80d3](https://github.com/MONEI/MONEI-WooCommerce/commit/f2d80d3)), closes [#158](https://github.com/MONEI/MONEI-WooCommerce/issues/158)

## 7.7.0 (2026-12-21)

-   feat: WebMCP checkout tools for browser agents (classic and Blocks) (#156) ([5b2570e](https://github.com/MONEI/MONEI-WooCommerce/commit/5b2570e)), closes [#156](https://github.com/MONEI/MONEI-WooCommerce/issues/156)
-   docs: CLAUDE.md names monei.js v3 (#155) ([cb04b0c](https://github.com/MONEI/MONEI-WooCommerce/commit/cb04b0c)), closes [#155](https://github.com/MONEI/MONEI-WooCommerce/issues/155)

## <small>7.6.2 (2026-12-21)</small>

-   fix(agent): late disable of the other mode, PAID_OUT after a lost SUCCEEDED (#153) ([add7b7b](https://github.com/MONEI/MONEI-WooCommerce/commit/add7b7b)), closes [#153](https://github.com/MONEI/MONEI-WooCommerce/issues/153)

## <small>7.6.1 (2026-12-21)</small>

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

## 7.6.0 (2026-12-16)

-   feat: add MONEI agent checkout for WooCommerce (#147) ([755f548](https://github.com/MONEI/MONEI-WooCommerce/commit/755f548)), closes [#147](https://github.com/MONEI/MONEI-WooCommerce/issues/147)

## <small>7.5.4 (2026-12-01)</small>

-   fix: pass WordPress Plugin Check and run it in CI (#146) ([2b75837](https://github.com/MONEI/MONEI-WooCommerce/commit/2b75837)), closes [#146](https://github.com/MONEI/MONEI-WooCommerce/issues/146)

## <small>7.5.3 (2026-11-30)</small>

-   fix: drop php-di so an old global psr/container cannot crash the plugin (#145) ([c09b839](https://github.com/MONEI/MONEI-WooCommerce/commit/c09b839)), closes [#145](https://github.com/MONEI/MONEI-WooCommerce/issues/145)
-   docs: format README and CHANGELOG after the 7.5.2 release (#144) ([59a8c66](https://github.com/MONEI/MONEI-WooCommerce/commit/59a8c66)), closes [#144](https://github.com/MONEI/MONEI-WooCommerce/issues/144)

## <small>7.5.2 (2026-11-27)</small>

-   fix(deps): update monei-php-sdk to 2.18.3 for Connect on MONEI's demo store (#143) ([d323dff](https://github.com/MONEI/MONEI-WooCommerce/commit/d323dff)), closes [#143](https://github.com/MONEI/MONEI-WooCommerce/issues/143)
-   test(ipn): mixed shop callbacks and the IPN status pass-through (#142) ([86df10c](https://github.com/MONEI/MONEI-WooCommerce/commit/86df10c)), closes [#142](https://github.com/MONEI/MONEI-WooCommerce/issues/142)

## <small>7.5.1 (2026-11-25)</small>

-   fix(ipn): refuse a signed callback of the other mode (#141) ([482397b](https://github.com/MONEI/MONEI-WooCommerce/commit/482397b)), closes [#141](https://github.com/MONEI/MONEI-WooCommerce/issues/141)

## 7.5.0 (2026-11-25)

-   feat: connect with MONEI (#140) ([39d84cc](https://github.com/MONEI/MONEI-WooCommerce/commit/39d84cc)), closes [#140](https://github.com/MONEI/MONEI-WooCommerce/issues/140)
-   fix: cap the shopper-posted values in the express refusal log ([54f72b7](https://github.com/MONEI/MONEI-WooCommerce/commit/54f72b7))
-   fix: log every refused express checkout order ([1fab155](https://github.com/MONEI/MONEI-WooCommerce/commit/1fab155))
-   fix: pin the express refusal log to ERROR and log the fallback message ([b303b08](https://github.com/MONEI/MONEI-WooCommerce/commit/b303b08))

## <small>7.4.2 (2026-11-07)</small>

-   fix: checkout page express fills a full billing address and uses the wallet's shipping pick (#138) ([81fd4a5](https://github.com/MONEI/MONEI-WooCommerce/commit/81fd4a5)), closes [#138](https://github.com/MONEI/MONEI-WooCommerce/issues/138)

## <small>7.4.1 (2026-11-07)</small>

-   fix: give express orders a full billing address when PayPal returns only a country (#136) ([c740681](https://github.com/MONEI/MONEI-WooCommerce/commit/c740681)), closes [#136](https://github.com/MONEI/MONEI-WooCommerce/issues/136)
-   chore(release): regenerate the readme in the release commit so WordPress.org gets the new changelog ([982bde6](https://github.com/MONEI/MONEI-WooCommerce/commit/982bde6)), closes [#137](https://github.com/MONEI/MONEI-WooCommerce/issues/137)
-   docs: regenerate readme changelog for 7.4.0 ([11d5727](https://github.com/MONEI/MONEI-WooCommerce/commit/11d5727))

## 7.4.0 (2026-11-07)

-   fix: send the guest session ID when the buyer creates an account at checkout (#135) ([b77e85a](https://github.com/MONEI/MONEI-WooCommerce/commit/b77e85a)), closes [#135](https://github.com/MONEI/MONEI-WooCommerce/issues/135)
-   fix: stop shoppers paying with another user's saved card (#132) ([72fde93](https://github.com/MONEI/MONEI-WooCommerce/commit/72fde93)), closes [#132](https://github.com/MONEI/MONEI-WooCommerce/issues/132)
-   test(e2e): cover MONEI customers and unbreak the PayPal express spec (#134) ([b0ddfa0](https://github.com/MONEI/MONEI-WooCommerce/commit/b0ddfa0)), closes [#134](https://github.com/MONEI/MONEI-WooCommerce/issues/134)
-   feat: link payments to MONEI customers and delete them with the WordPress user (#133) ([feeb9ca](https://github.com/MONEI/MONEI-WooCommerce/commit/feeb9ca)), closes [#133](https://github.com/MONEI/MONEI-WooCommerce/issues/133)
-   docs: regenerate readme changelog for 7.3.7 ([2c1c556](https://github.com/MONEI/MONEI-WooCommerce/commit/2c1c556))

## <small>7.3.7 (2026-10-22)</small>

-   fix(deps): update monei-php-sdk to 2.13 for bundled Guzzle security fixes (#131) ([adfdb48](https://github.com/MONEI/MONEI-WooCommerce/commit/adfdb48)), closes [#131](https://github.com/MONEI/MONEI-WooCommerce/issues/131)
-   docs: regenerate readme changelog for 7.3.6 ([720369d](https://github.com/MONEI/MONEI-WooCommerce/commit/720369d))

## <small>7.3.6 (2026-10-21)</small>

-   fix: harden order verification on customer return (#130) ([90114b7](https://github.com/MONEI/MONEI-WooCommerce/commit/90114b7)), closes [#130](https://github.com/MONEI/MONEI-WooCommerce/issues/130)
-   docs: regenerate readme changelog for 7.3.5 ([dfcb63b](https://github.com/MONEI/MONEI-WooCommerce/commit/dfcb63b))

## <small>7.3.5 (2026-10-20)</small>

-   fix: pass store language to MONEI components in classic checkout (#129) ([7005a38](https://github.com/MONEI/MONEI-WooCommerce/commit/7005a38)), closes [#129](https://github.com/MONEI/MONEI-WooCommerce/issues/129)
-   test(e2e): note express specs need a test account without a cardholder name rule (#128) ([3a381cb](https://github.com/MONEI/MONEI-WooCommerce/commit/3a381cb)), closes [#128](https://github.com/MONEI/MONEI-WooCommerce/issues/128)
-   docs: regenerate readme changelog for 7.3.4 ([c0dd4b9](https://github.com/MONEI/MONEI-WooCommerce/commit/c0dd4b9))

## <small>7.3.4 (2026-10-14)</small>

-   fix: stop gateway constructors from calling the payment methods API (#127) ([fa735a5](https://github.com/MONEI/MONEI-WooCommerce/commit/fa735a5)), closes [#127](https://github.com/MONEI/MONEI-WooCommerce/issues/127)
-   test: stop seeding the pre-7.3.0 card field layout (#125) ([5c848e4](https://github.com/MONEI/MONEI-WooCommerce/commit/5c848e4)), closes [#125](https://github.com/MONEI/MONEI-WooCommerce/issues/125)
-   docs: regenerate readme changelog for 7.3.3 ([af742a8](https://github.com/MONEI/MONEI-WooCommerce/commit/af742a8))

## <small>7.3.3 (2026-09-11)</small>

-   fix: centre the text in the card fields (#124) ([4e51138](https://github.com/MONEI/MONEI-WooCommerce/commit/4e51138)), closes [#124](https://github.com/MONEI/MONEI-WooCommerce/issues/124)
-   test: compare how the payment methods render at checkout (#122) ([a52e09d](https://github.com/MONEI/MONEI-WooCommerce/commit/a52e09d)), closes [#122](https://github.com/MONEI/MONEI-WooCommerce/issues/122)
-   test: fail the Bizum case when its availability cannot be determined (#123) ([f1b0ae3](https://github.com/MONEI/MONEI-WooCommerce/commit/f1b0ae3)), closes [#123](https://github.com/MONEI/MONEI-WooCommerce/issues/123)
-   docs: regenerate readme changelog for 7.3.2 ([b21bdd3](https://github.com/MONEI/MONEI-WooCommerce/commit/b21bdd3))

## <small>7.3.2 (2026-09-08)</small>

-   fix: stop polling the API on hosts where transients do not persist ([00797d1](https://github.com/MONEI/MONEI-WooCommerce/commit/00797d1))
-   style: align the UNAVAILABLE array the way phpcs wants it ([7111b93](https://github.com/MONEI/MONEI-WooCommerce/commit/7111b93))
-   docs: regenerate readme changelog for 7.3.1 ([95993a7](https://github.com/MONEI/MONEI-WooCommerce/commit/95993a7))

## <small>7.3.1 (2026-09-07)</small>

-   fix: cache a failed payment-methods lookup so a wrong key does not poll the API per render (#120) ([0fc7c17](https://github.com/MONEI/MONEI-WooCommerce/commit/0fc7c17)), closes [#120](https://github.com/MONEI/MONEI-WooCommerce/issues/120)
-   docs: regenerate readme changelog for 7.3.0 ([131ac73](https://github.com/MONEI/MONEI-WooCommerce/commit/131ac73))

## 7.3.0 (2026-08-27)

-   feat: show the card fields as separate fields by default (#119) ([9b6a1b2](https://github.com/MONEI/MONEI-WooCommerce/commit/9b6a1b2)), closes [#119](https://github.com/MONEI/MONEI-WooCommerce/issues/119)
-   chore: track the browser preview launch config ([e36eb5f](https://github.com/MONEI/MONEI-WooCommerce/commit/e36eb5f))
-   docs: regenerate readme changelog for 7.2.4 ([9689a4c](https://github.com/MONEI/MONEI-WooCommerce/commit/9689a4c))

## <small>7.2.4 (2026-08-27)</small>

-   fix: pre-authorize wallet payments and let the capture actually stick (#118) ([2da42fa](https://github.com/MONEI/MONEI-WooCommerce/commit/2da42fa)), closes [#118](https://github.com/MONEI/MONEI-WooCommerce/issues/118)
-   test: pay with express PayPal on a store that does not ship (#117) ([c70b798](https://github.com/MONEI/MONEI-WooCommerce/commit/c70b798)), closes [#117](https://github.com/MONEI/MONEI-WooCommerce/issues/117)
-   docs: regenerate readme changelog for 7.2.3 ([689a789](https://github.com/MONEI/MONEI-WooCommerce/commit/689a789))

## <small>7.2.3 (2026-08-26)</small>

-   test: skip the PayPal specs instead of failing when unconfigured ([ac21f78](https://github.com/MONEI/MONEI-WooCommerce/commit/ac21f78))
-   docs: regenerate readme changelog for 7.2.2 ([ec4dcb6](https://github.com/MONEI/MONEI-WooCommerce/commit/ec4dcb6))

## <small>7.2.2 (2026-08-26)</small>

-   test: pay with a real PayPal sandbox account end to end ([a3fdb41](https://github.com/MONEI/MONEI-WooCommerce/commit/a3fdb41))
-   test: pay with PayPal on the surface that can complete the order ([79ccdda](https://github.com/MONEI/MONEI-WooCommerce/commit/79ccdda))
-   fix: surface an express checkout failure on the cart, not only the checkout ([ae72255](https://github.com/MONEI/MONEI-WooCommerce/commit/ae72255))
-   docs: regenerate readme changelog for 7.2.1 ([19ef57a](https://github.com/MONEI/MONEI-WooCommerce/commit/19ef57a))

## <small>7.2.1 (2026-08-26)</small>

-   fix: report express failures on every surface, not just the checkout block ([87471bb](https://github.com/MONEI/MONEI-WooCommerce/commit/87471bb))
-   docs: regenerate readme changelog for 7.2.0 ([967c529](https://github.com/MONEI/MONEI-WooCommerce/commit/967c529))

## 7.2.0 (2026-08-26)

-   test: give the cart-restore case the billing its refusal path needs ([09322cc](https://github.com/MONEI/MONEI-WooCommerce/commit/09322cc))
-   fix: use the billing address when a wallet returns an empty shipping one ([09cd33d](https://github.com/MONEI/MONEI-WooCommerce/commit/09cd33d))
-   feat: cover the page while an express payment is being completed ([937df01](https://github.com/MONEI/MONEI-WooCommerce/commit/937df01))
-   docs: regenerate readme changelog for 7.1.3 ([4a917cf](https://github.com/MONEI/MONEI-WooCommerce/commit/4a917cf))

## <small>7.1.3 (2026-08-25)</small>

-   fix: size the single-line card field to match the cardholder input ([805d3e0](https://github.com/MONEI/MONEI-WooCommerce/commit/805d3e0))
-   docs: regenerate readme changelog for 7.1.2 ([c625d73](https://github.com/MONEI/MONEI-WooCommerce/commit/c625d73))

## <small>7.1.2 (2026-08-25)</small>

-   fix: keep the wallet button inside its container on blocks checkout ([be063e7](https://github.com/MONEI/MONEI-WooCommerce/commit/be063e7))
-   fix: stop the wallet container shifting when the button renders ([0cc63c2](https://github.com/MONEI/MONEI-WooCommerce/commit/0cc63c2))
-   docs: regenerate readme changelog for 7.1.1 ([9f28c17](https://github.com/MONEI/MONEI-WooCommerce/commit/9f28c17))

## <small>7.1.1 (2026-08-25)</small>

-   fix: do not register an express wallet the account cannot serve ([9467afb](https://github.com/MONEI/MONEI-WooCommerce/commit/9467afb))
-   fix: give the card field the same bottom margin as the cardholder field ([bb3478e](https://github.com/MONEI/MONEI-WooCommerce/commit/bb3478e))
-   fix: give the save-card checkbox its gap instead of padding the card field ([a0e256c](https://github.com/MONEI/MONEI-WooCommerce/commit/a0e256c))
-   fix: refuse an express order the wallet gave no email for ([9335fba](https://github.com/MONEI/MONEI-WooCommerce/commit/9335fba))
-   fix: stop reporting a dismissed wallet sheet as a checkout error ([1790ba9](https://github.com/MONEI/MONEI-WooCommerce/commit/1790ba9))
-   fix: stop string severities bypassing the log level and filing as errors ([3900a10](https://github.com/MONEI/MONEI-WooCommerce/commit/3900a10))
-   fix: tell the wallet when an address cannot be shipped to ([60e3597](https://github.com/MONEI/MONEI-WooCommerce/commit/60e3597))
-   docs: regenerate readme changelog for 7.1.0 ([c952589](https://github.com/MONEI/MONEI-WooCommerce/commit/c952589))

## 7.1.0 (2026-08-25)

-   docs: drop the key-shaped placeholder from the e2e setup ([6fb42e6](https://github.com/MONEI/MONEI-WooCommerce/commit/6fb42e6))
-   docs: hyphenate end-to-end ([2da6a7d](https://github.com/MONEI/MONEI-WooCommerce/commit/2da6a7d))
-   docs: match the e2e README to the wp-env suite ([3cfae74](https://github.com/MONEI/MONEI-WooCommerce/commit/3cfae74))
-   docs: name the key the e2e suite actually requires ([3eebdac](https://github.com/MONEI/MONEI-WooCommerce/commit/3eebdac))
-   docs: point the css lint example at the auto-fixer and refresh the release examples ([fc2cff9](https://github.com/MONEI/MONEI-WooCommerce/commit/fc2cff9))
-   docs: record the multi-package shipping limitation of express ([2e7c30b](https://github.com/MONEI/MONEI-WooCommerce/commit/2e7c30b))
-   docs: require node 22.13, the minimum pnpm 11 accepts ([f425dfd](https://github.com/MONEI/MONEI-WooCommerce/commit/f425dfd))
-   docs: update commands for pnpm ([b4554a1](https://github.com/MONEI/MONEI-WooCommerce/commit/b4554a1))
-   ci: honour MONEI_TEST_ACCOUNT_ID and fail on an account mismatch ([bd2e490](https://github.com/MONEI/MONEI-WooCommerce/commit/bd2e490))
-   ci: pin GitHub Actions to commit SHAs ([490bac9](https://github.com/MONEI/MONEI-WooCommerce/commit/490bac9))
-   ci: restrict workflow token scope and drop checkout credentials ([c532116](https://github.com/MONEI/MONEI-WooCommerce/commit/c532116))
-   ci: run the Jest and PHPUnit suites on every push ([deff5e3](https://github.com/MONEI/MONEI-WooCommerce/commit/deff5e3))
-   fix: ask the supported payment methods endpoint, not the deprecated one ([dd37356](https://github.com/MONEI/MONEI-WooCommerce/commit/dd37356))
-   fix: clear the wallet token on every express failure path ([920e50e](https://github.com/MONEI/MONEI-WooCommerce/commit/920e50e))
-   fix: escape values interpolated into gateway icon and card brand markup ([9b65330](https://github.com/MONEI/MONEI-WooCommerce/commit/9b65330))
-   fix: gate the new-install notice dismissal on a capability check ([616a21e](https://github.com/MONEI/MONEI-WooCommerce/commit/616a21e))
-   fix: keep payment methods when the MONEI lookup fails ([018b0f2](https://github.com/MONEI/MONEI-WooCommerce/commit/018b0f2))
-   fix: keep the borrowed cart until the server confirms its release ([b16fbbc](https://github.com/MONEI/MONEI-WooCommerce/commit/b16fbbc))
-   fix: load the MONEI SDK on the Bizum block checkout ([7ed5312](https://github.com/MONEI/MONEI-WooCommerce/commit/7ed5312))
-   fix: make formatting and sanitizer checks real gates ([7106cbf](https://github.com/MONEI/MONEI-WooCommerce/commit/7106cbf))
-   fix: make the express button style descriptions translatable ([21ca305](https://github.com/MONEI/MONEI-WooCommerce/commit/21ca305))
-   fix: match split card field styling to surrounding form inputs ([f5fa435](https://github.com/MONEI/MONEI-WooCommerce/commit/f5fa435))
-   fix: pass amount and currency to CardInput for monei.js v3 ([c186523](https://github.com/MONEI/MONEI-WooCommerce/commit/c186523))
-   fix: re-cache the payment methods fallback during an API outage ([0d0ee4d](https://github.com/MONEI/MONEI-WooCommerce/commit/0d0ee4d))
-   fix: register block script translations against the monei text domain ([6b9e532](https://github.com/MONEI/MONEI-WooCommerce/commit/6b9e532))
-   fix: reject express ajax replies that carry no usable body ([a32cfed](https://github.com/MONEI/MONEI-WooCommerce/commit/a32cfed))
-   fix: retry card init after a failed attempt and destroy the old card group ([5efe05b](https://github.com/MONEI/MONEI-WooCommerce/commit/5efe05b))
-   fix: round the cart total to minor units instead of truncating it ([47c4271](https://github.com/MONEI/MONEI-WooCommerce/commit/47c4271))
-   fix: run formatter after linters so prettier has the last word ([2155469](https://github.com/MONEI/MONEI-WooCommerce/commit/2155469))
-   fix: save the express session before calling the gateway ([37b5c00](https://github.com/MONEI/MONEI-WooCommerce/commit/37b5c00))
-   fix: stop express block payments running under the previous method ([3076218](https://github.com/MONEI/MONEI-WooCommerce/commit/3076218))
-   fix: stop the express payment observer from aborting non-express checkouts ([c20ffa9](https://github.com/MONEI/MONEI-WooCommerce/commit/c20ffa9))
-   fix: stop writing the whole cart snapshot to the log ([f35daf9](https://github.com/MONEI/MONEI-WooCommerce/commit/f35daf9))
-   fix: translate two strings in the plugin text domain instead of WooCommerce's ([187227f](https://github.com/MONEI/MONEI-WooCommerce/commit/187227f))
-   fix: trim CI secrets and name the key shape when MONEI refuses it ([19e852b](https://github.com/MONEI/MONEI-WooCommerce/commit/19e852b))
-   fix: wait for a pending amount update before tokenizing the card ([01b6813](https://github.com/MONEI/MONEI-WooCommerce/commit/01b6813))
-   test: add playwright e2e coverage for card payments ([5332374](https://github.com/MONEI/MONEI-WooCommerce/commit/5332374))
-   test: cover the Bizum block checkout SDK registration ([d830750](https://github.com/MONEI/MONEI-WooCommerce/commit/d830750))
-   test: cover the express amount check against the running server ([1ad9125](https://github.com/MONEI/MONEI-WooCommerce/commit/1ad9125))
-   test: give each e2e run its own MONEI order id range ([a133e70](https://github.com/MONEI/MONEI-WooCommerce/commit/a133e70))
-   test: keep answering 3DS challenges until the order lands ([a7c8640](https://github.com/MONEI/MONEI-WooCommerce/commit/a7c8640))
-   test: make the e2e tooling fail fast and diagnosably ([b087c66](https://github.com/MONEI/MONEI-WooCommerce/commit/b087c66))
-   test: pay a real express checkout order end to end ([02bcbfc](https://github.com/MONEI/MONEI-WooCommerce/commit/02bcbfc))
-   test: require both E2E site targets explicitly ([e3a7287](https://github.com/MONEI/MONEI-WooCommerce/commit/e3a7287))
-   test: run the Bizum component test only where MONEI offers Bizum ([55db567](https://github.com/MONEI/MONEI-WooCommerce/commit/55db567))
-   test: run the card journeys only where 3DS can complete ([ab26ffe](https://github.com/MONEI/MONEI-WooCommerce/commit/ab26ffe))
-   test: run the e2e suite against wp-env and pay a real express order ([2a1ec61](https://github.com/MONEI/MONEI-WooCommerce/commit/2a1ec61))
-   style: apply the project phpcs standard to the plugin bootstrap class ([90c22d0](https://github.com/MONEI/MONEI-WooCommerce/commit/90c22d0))
-   chore: add explicit stylelint config so prettier and stylelint agree ([2697d6b](https://github.com/MONEI/MONEI-WooCommerce/commit/2697d6b))
-   chore: bootstrap jest test infrastructure ([2df1d7b](https://github.com/MONEI/MONEI-WooCommerce/commit/2df1d7b))
-   chore: bootstrap phpunit for pure helper tests ([a3b7e57](https://github.com/MONEI/MONEI-WooCommerce/commit/a3b7e57))
-   chore: declare support for WordPress 7.0 and WooCommerce 11.0 ([3e30592](https://github.com/MONEI/MONEI-WooCommerce/commit/3e30592))
-   chore: gitignore local implementation plans ([ba53e44](https://github.com/MONEI/MONEI-WooCommerce/commit/ba53e44))
-   chore: migrate from yarn to pnpm ([8fe7f96](https://github.com/MONEI/MONEI-WooCommerce/commit/8fe7f96))
-   chore: regenerate the translation files for the express checkout strings ([6a3f61f](https://github.com/MONEI/MONEI-WooCommerce/commit/6a3f61f))
-   chore: release v7.0.3 ([ef8591e](https://github.com/MONEI/MONEI-WooCommerce/commit/ef8591e))
-   chore: translate the express checkout title ([dd2a593](https://github.com/MONEI/MONEI-WooCommerce/commit/dd2a593))
-   feat: add card field layout setting for split card fields ([b984c72](https://github.com/MONEI/MONEI-WooCommerce/commit/b984c72))
-   feat: add express cart details and shipping options endpoints ([3a7e901](https://github.com/MONEI/MONEI-WooCommerce/commit/3a7e901))
-   feat: add express checkout ajax handler scaffolding and bootstrap ([b2a092a](https://github.com/MONEI/MONEI-WooCommerce/commit/b2a092a))
-   feat: add express checkout settings and gating ([46be780](https://github.com/MONEI/MONEI-WooCommerce/commit/46be780))
-   feat: add express checkout wallet buttons to the cart page ([7c12c27](https://github.com/MONEI/MONEI-WooCommerce/commit/7c12c27))
-   feat: add express checkout wallet buttons to the checkout page ([1f50315](https://github.com/MONEI/MONEI-WooCommerce/commit/1f50315))
-   feat: add express checkout wallet buttons to the product page ([bfb3b7b](https://github.com/MONEI/MONEI-WooCommerce/commit/bfb3b7b))
-   feat: add split card fields to blocks checkout ([0ca3a45](https://github.com/MONEI/MONEI-WooCommerce/commit/0ca3a45))
-   feat: add split card fields to classic checkout ([cf4a864](https://github.com/MONEI/MONEI-WooCommerce/commit/cf4a864))
-   feat: add the PayPal express checkout button to all three surfaces ([c3a0bd1](https://github.com/MONEI/MONEI-WooCommerce/commit/c3a0bd1))
-   feat: add useMoneiCardGroup hook for split card fields ([19589de](https://github.com/MONEI/MONEI-WooCommerce/commit/19589de))
-   feat: create the express order server side and verify its amount ([8fef615](https://github.com/MONEI/MONEI-WooCommerce/commit/8fef615))
-   feat: let express checkout renew subscription products ([1d03892](https://github.com/MONEI/MONEI-WooCommerce/commit/1d03892))
-   feat: migrate monei.js from v2 to v3 ([7daa493](https://github.com/MONEI/MONEI-WooCommerce/commit/7daa493))
-   feat: normalize express wallet addresses and update shipping method ([3e231d9](https://github.com/MONEI/MONEI-WooCommerce/commit/3e231d9))
-   feat: save and restore the cart around a product page express payment ([7ec3c0b](https://github.com/MONEI/MONEI-WooCommerce/commit/7ec3c0b))
-   feat: style split card fields ([a628e54](https://github.com/MONEI/MONEI-WooCommerce/commit/a628e54))
-   refactor: replace deprecated createToken with instance.submit ([093e5d1](https://github.com/MONEI/MONEI-WooCommerce/commit/093e5d1))
-   refactor: simplify the express beacon field assembly ([8e756de](https://github.com/MONEI/MONEI-WooCommerce/commit/8e756de))

## <small>7.0.3 (2026-03-26)</small>

-   fix: filter release commits and standardize markdown headers in readme generator ([e9491b3](https://github.com/MONEI/MONEI-WooCommerce/commit/e9491b3))
-   fix: skip token creation in CC block checkout redirect mode ([b8e1ff8](https://github.com/MONEI/MONEI-WooCommerce/commit/b8e1ff8))

## <small>7.0.2 (2025-11-20)</small>

-   fix: prevent wp_sanitize_redirect from stripping domain in payment URLs ([a982699](https://github.com/MONEI/MONEI-WooCommerce/commit/a982699))
-   chore: release v7.0.1 ([bcc62ab](https://github.com/MONEI/MONEI-WooCommerce/commit/bcc62ab))

## <small>7.0.1 (2025-10-14)</small>

-   fix: upgrade to PHP 8.0+ to resolve PHP-DI compatibility issue ([95f9ffd](https://github.com/MONEI/MONEI-WooCommerce/commit/95f9ffd))

### BREAKING CHANGE

-   PHP 7.4 users cannot upgrade. PHP 8.0 is now the
    minimum required version. PHP 7.4 reached end-of-life in November

2022. WordPress 6.8 officially supports PHP 8.0-8.3.

## 7.0.0 (2025-10-10)

-   chore: add PHPCS rule to enforce namespace use statements ([248d8bb](https://github.com/MONEI/MONEI-WooCommerce/commit/248d8bb))
-   chore: add PHPCS rule to enforce use statements over fully qualified names ([eb53879](https://github.com/MONEI/MONEI-WooCommerce/commit/eb53879))
-   chore: release v6.4.0 ([d3f0067](https://github.com/MONEI/MONEI-WooCommerce/commit/d3f0067))
-   chore: remove pre-push hook to prevent direct pushes to master/main branch ([abad3bf](https://github.com/MONEI/MONEI-WooCommerce/commit/abad3bf))
-   chore: setup comprehensive linting workflow with lint-staged ([db39b8a](https://github.com/MONEI/MONEI-WooCommerce/commit/db39b8a))
-   chore: update .gitignore and package.json for translation support ([f8b1cbe](https://github.com/MONEI/MONEI-WooCommerce/commit/f8b1cbe))
-   chore: update GitHub Actions workflow for code quality checks ([24c8082](https://github.com/MONEI/MONEI-WooCommerce/commit/24c8082))
-   fix: add has_fields() method to CC gateway for component mode visibility ([0efb59f](https://github.com/MONEI/MONEI-WooCommerce/commit/0efb59f))
-   fix: add hide logo option to Apple/Google Pay ([af7e120](https://github.com/MONEI/MONEI-WooCommerce/commit/af7e120))
-   fix: add include for payment method display and fix PHPStan errors ([70ca589](https://github.com/MONEI/MONEI-WooCommerce/commit/70ca589))
-   fix: add null checks and fallbacks to all classic payment methods ([0488427](https://github.com/MONEI/MONEI-WooCommerce/commit/0488427))
-   fix: allow payment retry recovery for failed orders in classic checkout ([4f2adce](https://github.com/MONEI/MONEI-WooCommerce/commit/4f2adce))
-   fix: always include payment ID in card payment redirect URL ([8d3f062](https://github.com/MONEI/MONEI-WooCommerce/commit/8d3f062))
-   fix: Apple Pay domain verification automatic registration ([354e290](https://github.com/MONEI/MONEI-WooCommerce/commit/354e290))
-   fix: conditionally render monei-text span in blocks checkout labels ([bcfa80f](https://github.com/MONEI/MONEI-WooCommerce/commit/bcfa80f))
-   fix: correct card input container padding to zero ([499c7fe](https://github.com/MONEI/MONEI-WooCommerce/commit/499c7fe))
-   fix: display error text in cardholder name validation ([45cdfa9](https://github.com/MONEI/MONEI-WooCommerce/commit/45cdfa9))
-   fix: ensure consistent fieldset layout across all payment methods ([f9a1625](https://github.com/MONEI/MONEI-WooCommerce/commit/f9a1625))
-   fix: filter card brands by key instead of localized title ([3db424c](https://github.com/MONEI/MONEI-WooCommerce/commit/3db424c))
-   fix: filter default card brand by key instead of localized title ([866070b](https://github.com/MONEI/MONEI-WooCommerce/commit/866070b))
-   fix: fix redirect mode for payment methods and description field visibility ([624872e](https://github.com/MONEI/MONEI-WooCommerce/commit/624872e))
-   fix: handle dynamic form IDs in Bizum create_hidden_input ([bd25b6b](https://github.com/MONEI/MONEI-WooCommerce/commit/bd25b6b))
-   fix: handle error objects properly in classic checkout and hooks ([fee6b06](https://github.com/MONEI/MONEI-WooCommerce/commit/fee6b06))
-   fix: harden amount validation to prevent replay attacks ([26b9a35](https://github.com/MONEI/MONEI-WooCommerce/commit/26b9a35))
-   fix: hide description in component mode for Bizum Classic checkout ([074b5c0](https://github.com/MONEI/MONEI-WooCommerce/commit/074b5c0))
-   fix: hide description in component mode for CC Blocks checkout ([bea5f04](https://github.com/MONEI/MONEI-WooCommerce/commit/bea5f04))
-   fix: improve Apple/Google Pay title hiding and standardize settings field order ([435162b](https://github.com/MONEI/MONEI-WooCommerce/commit/435162b))
-   fix: improve payment component re-initialization and code quality ([eaf9107](https://github.com/MONEI/MONEI-WooCommerce/commit/eaf9107))
-   fix: improve payment method description field behavior and consistency ([32cb917](https://github.com/MONEI/MONEI-WooCommerce/commit/32cb917))
-   fix: improve payment method label spacing ([1ef97b6](https://github.com/MONEI/MONEI-WooCommerce/commit/1ef97b6))
-   fix: improve spacing and layout in monei-label-container ([92f8094](https://github.com/MONEI/MONEI-WooCommerce/commit/92f8094))
-   fix: migrate onCheckoutSuccess to async/await pattern with proper response objects ([c1b4a38](https://github.com/MONEI/MONEI-WooCommerce/commit/c1b4a38))
-   fix: move MONEI_MAIN_FILE constant to bootstrap file and fix type hints ([953cdab](https://github.com/MONEI/MONEI-WooCommerce/commit/953cdab))
-   fix: move PHPStan to pre-commit to catch errors immediately ([c370b92](https://github.com/MONEI/MONEI-WooCommerce/commit/c370b92))
-   fix: prevent blocks detection from blocking scripts on order-pay pages ([4fb3443](https://github.com/MONEI/MONEI-WooCommerce/commit/4fb3443))
-   fix: prevent classic checkout CSS from loading on blocks checkout ([0f25185](https://github.com/MONEI/MONEI-WooCommerce/commit/0f25185))
-   fix: prevent race conditions in payment processing with atomic locks ([8561db1](https://github.com/MONEI/MONEI-WooCommerce/commit/8561db1))
-   fix: properly format card gateway description in redirect mode ([30adf5d](https://github.com/MONEI/MONEI-WooCommerce/commit/30adf5d))
-   fix: refactor Apple/Google Pay component and fix React hooks violations ([e9bb3ef](https://github.com/MONEI/MONEI-WooCommerce/commit/e9bb3ef))
-   fix: resolve all PHPStan type safety errors ([f36f8c5](https://github.com/MONEI/MONEI-WooCommerce/commit/f36f8c5))
-   fix: resolve conflicting CSS margin/padding properties ([c7fabb9](https://github.com/MONEI/MONEI-WooCommerce/commit/c7fabb9))
-   fix: resolve infinite render loop and tokenization checkbox issues ([2a894d5](https://github.com/MONEI/MONEI-WooCommerce/commit/2a894d5))
-   fix: resolve order-pay page issues for all payment methods ([8aa2787](https://github.com/MONEI/MONEI-WooCommerce/commit/8aa2787))
-   fix: resolve PHPCS security warnings ([4d2665f](https://github.com/MONEI/MONEI-WooCommerce/commit/4d2665f))
-   fix: resolve redirect mode and race condition issues for Bizum/PayPal ([dd538d9](https://github.com/MONEI/MONEI-WooCommerce/commit/dd538d9))
-   fix: stabilize React hooks and fix function initialization order ([02ed272](https://github.com/MONEI/MONEI-WooCommerce/commit/02ed272))
-   fix: stabilize React hooks to prevent excessive re-renders ([0e40a91](https://github.com/MONEI/MONEI-WooCommerce/commit/0e40a91))
-   fix: standardize payment method labels and configure ESLint ([7f2cf64](https://github.com/MONEI/MONEI-WooCommerce/commit/7f2cf64))
-   fix: standardize redirect mode field names across payment methods ([9f9c47a](https://github.com/MONEI/MONEI-WooCommerce/commit/9f9c47a))
-   fix: update payment request amounts on cart changes in blocks checkout ([13e7fa4](https://github.com/MONEI/MONEI-WooCommerce/commit/13e7fa4))
-   fix: use correct option key for order completion setting in redirect ([d9d2c41](https://github.com/MONEI/MONEI-WooCommerce/commit/d9d2c41))
-   fix: use custom overlay class to prevent WooCommerce spinner ([c6d7deb](https://github.com/MONEI/MONEI-WooCommerce/commit/c6d7deb))
-   fix: wrap redirect description in div for proper rendering in classic checkout ([3c29598](https://github.com/MONEI/MONEI-WooCommerce/commit/3c29598))
-   feat: add (Test Mode) suffix to payment method titles in checkout ([4dcfffd](https://github.com/MONEI/MONEI-WooCommerce/commit/4dcfffd))
-   feat: add dynamic card brand icons to credit card payment method ([a9850a7](https://github.com/MONEI/MONEI-WooCommerce/commit/a9850a7))
-   feat: add extensive debug logging to Apple Pay domain registration ([362a39c](https://github.com/MONEI/MONEI-WooCommerce/commit/362a39c))
-   feat: add hide title option for all payment methods ([3f3315d](https://github.com/MONEI/MONEI-WooCommerce/commit/3f3315d))
-   feat: add internationalization support with 13 languages ([3ed2918](https://github.com/MONEI/MONEI-WooCommerce/commit/3ed2918))
-   feat: add method description to Apple/Google Pay gateway ([a78995b](https://github.com/MONEI/MONEI-WooCommerce/commit/a78995b))
-   feat: add PHPStan static analysis and PayPal classic mode ([837b0d7](https://github.com/MONEI/MONEI-WooCommerce/commit/837b0d7))
-   feat: add Prettier code formatter integration ([28d0bf1](https://github.com/MONEI/MONEI-WooCommerce/commit/28d0bf1))
-   feat: add separate titles for Apple Pay and Google Pay with conditional display ([9fb5bec](https://github.com/MONEI/MONEI-WooCommerce/commit/9fb5bec))
-   feat: add skeleton loading for payment request components ([c8bf857](https://github.com/MONEI/MONEI-WooCommerce/commit/c8bf857))
-   feat: add user-friendly localized error messages ([8d544ae](https://github.com/MONEI/MONEI-WooCommerce/commit/8d544ae))
-   feat: auto-format JSON style settings on save ([0e1dfe6](https://github.com/MONEI/MONEI-WooCommerce/commit/0e1dfe6))
-   feat: display payment method label in admin and customer views ([55d0811](https://github.com/MONEI/MONEI-WooCommerce/commit/55d0811))
-   feat: enhance IPN webhook handler with enterprise-grade reliability ([4f3628c](https://github.com/MONEI/MONEI-WooCommerce/commit/4f3628c))
-   feat: implement log level system with performance optimizations ([7664d63](https://github.com/MONEI/MONEI-WooCommerce/commit/7664d63))
-   feat: improve settings descriptions and UI consistency ([4386c2a](https://github.com/MONEI/MONEI-WooCommerce/commit/4386c2a))
-   feat: move orderdo and pre-authorize to global settings ([b2159c4](https://github.com/MONEI/MONEI-WooCommerce/commit/b2159c4))
-   feat: show payment method descriptions only in redirect mode ([2fce098](https://github.com/MONEI/MONEI-WooCommerce/commit/2fce098))
-   feat: show Test account badge consistently for all payment methods ([4f958e2](https://github.com/MONEI/MONEI-WooCommerce/commit/4f958e2))
-   feat: standardize payment method descriptions ([d2d0cd8](https://github.com/MONEI/MONEI-WooCommerce/commit/d2d0cd8))
-   feat: update default PayPal style to include disableMaxWidth ([24ef194](https://github.com/MONEI/MONEI-WooCommerce/commit/24ef194))
-   refactor: clean up Apple Pay domain registration debug logging ([134f866](https://github.com/MONEI/MONEI-WooCommerce/commit/134f866))
-   refactor: configure PHPStan to scan actual includes files instead of stubs ([53db43d](https://github.com/MONEI/MONEI-WooCommerce/commit/53db43d))
-   refactor: convert Bizum/PayPal classic params to camelCase ([ac52d42](https://github.com/MONEI/MONEI-WooCommerce/commit/ac52d42))
-   refactor: extract common instance creation logic in PayPal and Bizum components ([a81eac4](https://github.com/MONEI/MONEI-WooCommerce/commit/a81eac4))
-   refactor: fix CSS class naming and remove duplicate method ([ea72233](https://github.com/MONEI/MONEI-WooCommerce/commit/ea72233))
-   refactor: improve Apple Pay / Google Pay naming ([cbb1556](https://github.com/MONEI/MONEI-WooCommerce/commit/cbb1556))
-   refactor: improve button state management and clean up CSS ([e2f74d9](https://github.com/MONEI/MONEI-WooCommerce/commit/e2f74d9))
-   refactor: remove duplicate method and overly broad event handler ([33371d3](https://github.com/MONEI/MONEI-WooCommerce/commit/33371d3))
-   refactor: remove locking mechanism and idempotency flag ([0109306](https://github.com/MONEI/MONEI-WooCommerce/commit/0109306))
-   refactor: reorder settings fields to place description after redirect mode ([f8fd9b5](https://github.com/MONEI/MONEI-WooCommerce/commit/f8fd9b5))
-   refactor: separate classic and blocks checkout CSS files ([aaa14b6](https://github.com/MONEI/MONEI-WooCommerce/commit/aaa14b6))
-   refactor: standardize all blocks params to camelCase ([7eab4e3](https://github.com/MONEI/MONEI-WooCommerce/commit/7eab4e3))
-   refactor: standardize all localized params to camelCase ([eda9920](https://github.com/MONEI/MONEI-WooCommerce/commit/eda9920))
-   refactor: streamline payment method initialization and enhance error handling ([9c04008](https://github.com/MONEI/MONEI-WooCommerce/commit/9c04008))
-   refactor: use React state for error handling in blocks payment methods ([a825329](https://github.com/MONEI/MONEI-WooCommerce/commit/a825329))
-   docs: add critical warning against using --no-verify ([ebe46bd](https://github.com/MONEI/MONEI-WooCommerce/commit/ebe46bd))
-   style: align card brand icons to the right on mobile ([34b67cd](https://github.com/MONEI/MONEI-WooCommerce/commit/34b67cd))
-   style: make card brand icons responsive with flex-wrap ([903f01c](https://github.com/MONEI/MONEI-WooCommerce/commit/903f01c))
-   style: normalize CSS units to use em instead of px ([3fd55a1](https://github.com/MONEI/MONEI-WooCommerce/commit/3fd55a1))
-   style: prevent payment method title text from wrapping ([9267c10](https://github.com/MONEI/MONEI-WooCommerce/commit/9267c10))

### BREAKING CHANGE

-   Removed lock and \_monei_payment_id_processed flag

Analysis revealed WooCommerce creates orders BEFORE payment (unlike PrestaShop),
so duplicate order creation is impossible. The lock and processed flag were:

1. Broken - wp_cache not persistent without external cache
2. Harmful - flag blocked AUTHORIZED→SUCCEEDED and SUCCEEDED→REFUNDED transitions
3. Unnecessary - WooCommerce's payment_complete() is already idempotent

Removed components:

-   WC_Monei_Lock_Helper class
-   Lock acquisition/release in IPN and redirect handlers
-   \_monei_payment_id_processed flag checks and setting
-   wp_cache stubs from PHPStan bootstrap

The order status check provides sufficient protection against duplicate processing.
Any duplicate order notes are cosmetic and acceptable.

## 6.4.0 (2025-10-01)

-   feat: add custom readme generator to show latest 10 releases ([371e09c](https://github.com/MONEI/MONEI-WooCommerce/commit/371e09c))
-   feat: configure GitHub release notes with conventional changelog ([226db8f](https://github.com/MONEI/MONEI-WooCommerce/commit/226db8f))
-   chore: release v6.3.10 ([86d825a](https://github.com/MONEI/MONEI-WooCommerce/commit/86d825a))
-   chore: release v6.3.11 ([184814d](https://github.com/MONEI/MONEI-WooCommerce/commit/184814d))
-   chore: release v6.3.12 ([e119cc1](https://github.com/MONEI/MONEI-WooCommerce/commit/e119cc1))
-   chore: remove unused generate-wp-readme package ([4e06b1b](https://github.com/MONEI/MONEI-WooCommerce/commit/4e06b1b))
-   chore: update CHANGELOG.md with corrected tag hash ([f9b0dfa](https://github.com/MONEI/MONEI-WooCommerce/commit/f9b0dfa))
-   fix: add changelog length limit to show all versions ([c135b7c](https://github.com/MONEI/MONEI-WooCommerce/commit/c135b7c))
-   fix: correct changelog template to show actual 6.3.8 release ([0efe693](https://github.com/MONEI/MONEI-WooCommerce/commit/0efe693))
-   fix: limit changelog to last 10 releases ([1a3f468](https://github.com/MONEI/MONEI-WooCommerce/commit/1a3f468))
-   fix: normalize changelog chronological order ([a3b1d8a](https://github.com/MONEI/MONEI-WooCommerce/commit/a3b1d8a))
-   fix: show all changelog versions, remove manual entries ([dbd53a1](https://github.com/MONEI/MONEI-WooCommerce/commit/dbd53a1))

## <small>6.3.12 (2025-10-01)</small>

-   fix: add changelog length limit to show all versions ([c135b7c](https://github.com/MONEI/MONEI-WooCommerce/commit/c135b7c))
-   fix: correct changelog template to show actual 6.3.8 release ([0efe693](https://github.com/MONEI/MONEI-WooCommerce/commit/0efe693))
-   fix: limit changelog to last 10 releases ([1a3f468](https://github.com/MONEI/MONEI-WooCommerce/commit/1a3f468))
-   fix: normalize changelog chronological order ([a3b1d8a](https://github.com/MONEI/MONEI-WooCommerce/commit/a3b1d8a))
-   chore: release v6.3.10 ([86d825a](https://github.com/MONEI/MONEI-WooCommerce/commit/86d825a))
-   chore: release v6.3.11 ([184814d](https://github.com/MONEI/MONEI-WooCommerce/commit/184814d))
-   chore: release v6.3.12 ([af4cda6](https://github.com/MONEI/MONEI-WooCommerce/commit/af4cda6))
-   chore: update CHANGELOG.md with corrected tag hash ([f9b0dfa](https://github.com/MONEI/MONEI-WooCommerce/commit/f9b0dfa))

## <small>6.3.9 (2025-10-01)</small>

-   Fix amount when checkout data is updated ([2013a03](https://github.com/MONEI/MONEI-WooCommerce/commit/2013a03))
-   Fix card input style ([6c12a5a](https://github.com/MONEI/MONEI-WooCommerce/commit/6c12a5a))
-   Remove minified assets from vcs ([5a6fd99](https://github.com/MONEI/MONEI-WooCommerce/commit/5a6fd99))
-   Update monei sdk ([38a134a](https://github.com/MONEI/MONEI-WooCommerce/commit/38a134a))
-   Update setUserAgent to include comment ([f6d85df](https://github.com/MONEI/MONEI-WooCommerce/commit/f6d85df))
-   chore: add auto-generated CHANGELOG.md ([50e9983](https://github.com/MONEI/MONEI-WooCommerce/commit/50e9983))
-   chore: auto-remove README.md after generation ([b299478](https://github.com/MONEI/MONEI-WooCommerce/commit/b299478))
-   chore: modernize build and release pipeline ([21384f0](https://github.com/MONEI/MONEI-WooCommerce/commit/21384f0))
-   chore: release v6.3.9 ([79b2f41](https://github.com/MONEI/MONEI-WooCommerce/commit/79b2f41))
-   chore: remove redundant changelog.txt ([1703044](https://github.com/MONEI/MONEI-WooCommerce/commit/1703044))
-   chore: remove unnecessary README.md auto-deletion ([86c727e](https://github.com/MONEI/MONEI-WooCommerce/commit/86c727e))
-   chore: setup automated changelog generation ([e83b384](https://github.com/MONEI/MONEI-WooCommerce/commit/e83b384))
-   fix: properly configure changelog generation with placeholder ([2cefc8c](https://github.com/MONEI/MONEI-WooCommerce/commit/2cefc8c))
-   fix: remove version limit from changelog generation ([cfe33a3](https://github.com/MONEI/MONEI-WooCommerce/commit/cfe33a3))
-   fix: run changelog generation after tag creation ([f9aedb5](https://github.com/MONEI/MONEI-WooCommerce/commit/f9aedb5))
-   fix: specify main plugin file for generate-wp-readme ([f93edd3](https://github.com/MONEI/MONEI-WooCommerce/commit/f93edd3))
-   fix: update 6.3.9 changelog entry with correct date and content ([6050b35](https://github.com/MONEI/MONEI-WooCommerce/commit/6050b35))
-   refactor: move release-it config to separate file ([18bf445](https://github.com/MONEI/MONEI-WooCommerce/commit/18bf445))
-   docs: document changelog generation system ([3217a25](https://github.com/MONEI/MONEI-WooCommerce/commit/3217a25))

## <small>6.3.8 (2025-09-10)</small>

-   Add 3ds credit card automated tests ([0c7faf9](https://github.com/MONEI/MONEI-WooCommerce/commit/0c7faf9))
-   Add api key and method visibility tests ([cf6615a](https://github.com/MONEI/MONEI-WooCommerce/commit/cf6615a))
-   Add Bizum processor ([d266a94](https://github.com/MONEI/MONEI-WooCommerce/commit/d266a94))
-   Add bizum success and fail ([80909a4](https://github.com/MONEI/MONEI-WooCommerce/commit/80909a4))
-   Add cc vaulting tests ([a955cb4](https://github.com/MONEI/MONEI-WooCommerce/commit/a955cb4))
-   Add data-testid ([11abfd9](https://github.com/MONEI/MONEI-WooCommerce/commit/11abfd9))
-   Add e2e tests for transactions ([ca8c7c5](https://github.com/MONEI/MONEI-WooCommerce/commit/ca8c7c5))
-   Add google tests ([ceab68d](https://github.com/MONEI/MONEI-WooCommerce/commit/ceab68d))
-   Add missing space in webhook notice ([4d4a5a1](https://github.com/MONEI/MONEI-WooCommerce/commit/4d4a5a1))
-   Add order to clean up ([0f6d32e](https://github.com/MONEI/MONEI-WooCommerce/commit/0f6d32e))
-   add pay-order-page tests ([1083afc](https://github.com/MONEI/MONEI-WooCommerce/commit/1083afc))
-   Add PayPal processor tests ([8ced045](https://github.com/MONEI/MONEI-WooCommerce/commit/8ced045))
-   Add settings shortcut to plugins page ([dbcd179](https://github.com/MONEI/MONEI-WooCommerce/commit/dbcd179))
-   Add transaction component no 3ds working ([3a3f6ff](https://github.com/MONEI/MONEI-WooCommerce/commit/3a3f6ff))
-   Add transaction hosted working ([51330f9](https://github.com/MONEI/MONEI-WooCommerce/commit/51330f9))
-   Add user setup ([54fe52e](https://github.com/MONEI/MONEI-WooCommerce/commit/54fe52e))
-   Call hook directly ([fe83d7e](https://github.com/MONEI/MONEI-WooCommerce/commit/fe83d7e))
-   Extract method ([6485670](https://github.com/MONEI/MONEI-WooCommerce/commit/6485670))
-   Fix incorrect method call and ignored return value ([898c83d](https://github.com/MONEI/MONEI-WooCommerce/commit/898c83d))
-   Fix pages and product creation ([3846588](https://github.com/MONEI/MONEI-WooCommerce/commit/3846588))
-   Global setup create products ([3a8e0ef](https://github.com/MONEI/MONEI-WooCommerce/commit/3a8e0ef))
-   Improve token creation ([7857d47](https://github.com/MONEI/MONEI-WooCommerce/commit/7857d47))
-   Log in case of error ([14380b8](https://github.com/MONEI/MONEI-WooCommerce/commit/14380b8))
-   Migrate keys in case no credit card setting was saved ([0f9efa0](https://github.com/MONEI/MONEI-WooCommerce/commit/0f9efa0))
-   Refactor apple-google and cc scripts into react components ([fda37d4](https://github.com/MONEI/MONEI-WooCommerce/commit/fda37d4))
-   Refactor ApplePay and GooglePay into separate gateway ([44fa266](https://github.com/MONEI/MONEI-WooCommerce/commit/44fa266))
-   Refactor to reduce db calls ([1b1432d](https://github.com/MONEI/MONEI-WooCommerce/commit/1b1432d))
-   Remove automated tests from this PR ([302c9af](https://github.com/MONEI/MONEI-WooCommerce/commit/302c9af))
-   Remove log and follow convention ([ee74140](https://github.com/MONEI/MONEI-WooCommerce/commit/ee74140))
-   remove logs ([9ca86e9](https://github.com/MONEI/MONEI-WooCommerce/commit/9ca86e9))
-   Remove looking into settings again when updating keys ([e484889](https://github.com/MONEI/MONEI-WooCommerce/commit/e484889))
-   Remove old payment methods transients on activation and update ([c1cbad1](https://github.com/MONEI/MONEI-WooCommerce/commit/c1cbad1))
-   Revert version to 6.3.6 in package.json ([6edd048](https://github.com/MONEI/MONEI-WooCommerce/commit/6edd048))
-   Set user agent in client after instantiation ([a23d91c](https://github.com/MONEI/MONEI-WooCommerce/commit/a23d91c))
-   Update after:bump hook in package.json to remove build command ([c1d8f31](https://github.com/MONEI/MONEI-WooCommerce/commit/c1d8f31))
-   Update changelog ([544f709](https://github.com/MONEI/MONEI-WooCommerce/commit/544f709))
-   Update changelog ([4279361](https://github.com/MONEI/MONEI-WooCommerce/commit/4279361))
-   Update dependencies ([d1d8323](https://github.com/MONEI/MONEI-WooCommerce/commit/d1d8323))
-   Update package manager version ([ab66343](https://github.com/MONEI/MONEI-WooCommerce/commit/ab66343))
-   Update package version to 6.3.6 ([859bde9](https://github.com/MONEI/MONEI-WooCommerce/commit/859bde9))
-   Update plugin version for 6.3.7 release ([f00178c](https://github.com/MONEI/MONEI-WooCommerce/commit/f00178c))
-   Update tests ([6626d08](https://github.com/MONEI/MONEI-WooCommerce/commit/6626d08))
-   Update tests ([116fbfb](https://github.com/MONEI/MONEI-WooCommerce/commit/116fbfb))
-   Update to 6.3.6 version for release ([e60b6ac](https://github.com/MONEI/MONEI-WooCommerce/commit/e60b6ac))
-   Update version number ([4bb2309](https://github.com/MONEI/MONEI-WooCommerce/commit/4bb2309))
-   Update version number ([9966921](https://github.com/MONEI/MONEI-WooCommerce/commit/9966921))
-   Update version number ([1276822](https://github.com/MONEI/MONEI-WooCommerce/commit/1276822))
-   Update version to 6.3.7 in readme and package.json ([279670b](https://github.com/MONEI/MONEI-WooCommerce/commit/279670b))
-   Uppercase Key in API Key ([1d263b1](https://github.com/MONEI/MONEI-WooCommerce/commit/1d263b1))
-   Use rounding ([cb79abd](https://github.com/MONEI/MONEI-WooCommerce/commit/cb79abd))
-   Use Woo api client ([9c5362d](https://github.com/MONEI/MONEI-WooCommerce/commit/9c5362d))
-   chore: release v6.3.8 ([9bed803](https://github.com/MONEI/MONEI-WooCommerce/commit/9bed803))

## <small>6.3.5 (2025-06-04)</small>

-   Add 30 seconds caching ([73a4d1a](https://github.com/MONEI/MONEI-WooCommerce/commit/73a4d1a))
-   Change payment methods check to sdk ([5e045eb](https://github.com/MONEI/MONEI-WooCommerce/commit/5e045eb))
-   Remove cofidis ([fef0d3b](https://github.com/MONEI/MONEI-WooCommerce/commit/fef0d3b))
-   Require php 7.4 for the package ([841acfb](https://github.com/MONEI/MONEI-WooCommerce/commit/841acfb))
-   Update version to 6.3.5 for release ([ba2437a](https://github.com/MONEI/MONEI-WooCommerce/commit/ba2437a))

## <small>6.3.4 (2025-05-30)</small>

-   Copy old keys only when no new keys are there ([14b066f](https://github.com/MONEI/MONEI-WooCommerce/commit/14b066f))
-   Declare $handler to avoid dynamic-property deprecation ([0a4aa60](https://github.com/MONEI/MONEI-WooCommerce/commit/0a4aa60))
-   Delete old key options ([131f7f8](https://github.com/MONEI/MONEI-WooCommerce/commit/131f7f8))
-   Do not load script if there is redirect flow setting ([64f7135](https://github.com/MONEI/MONEI-WooCommerce/commit/64f7135))
-   Do not load script if there is redirect flow setting ([0265b73](https://github.com/MONEI/MONEI-WooCommerce/commit/0265b73))
-   Fix live account description ([aa3005c](https://github.com/MONEI/MONEI-WooCommerce/commit/aa3005c))
-   Fix subscription check when no subscription present ([c23050e](https://github.com/MONEI/MONEI-WooCommerce/commit/c23050e))
-   Get correct account id for classic checkout ([865d23d](https://github.com/MONEI/MONEI-WooCommerce/commit/865d23d))
-   Remove bizum and google/apple when subs ([b4c7df6](https://github.com/MONEI/MONEI-WooCommerce/commit/b4c7df6))
-   Remove redundant parameter() call and simplify factory ([404e237](https://github.com/MONEI/MONEI-WooCommerce/commit/404e237))
-   Return boolean when cart has subscription with yith ([5852018](https://github.com/MONEI/MONEI-WooCommerce/commit/5852018))
-   Send correct token to PayPal component ([d0c74fa](https://github.com/MONEI/MONEI-WooCommerce/commit/d0c74fa))
-   Show API key settings button even no gateway available ([fdec15c](https://github.com/MONEI/MONEI-WooCommerce/commit/fdec15c))
-   Show CC when subscription in Block ([2f851a5](https://github.com/MONEI/MONEI-WooCommerce/commit/2f851a5))
-   Update changelog, readme and version ([474c3c6](https://github.com/MONEI/MONEI-WooCommerce/commit/474c3c6))
-   Update date for release ([b2182d5](https://github.com/MONEI/MONEI-WooCommerce/commit/b2182d5))
-   Update readme ([0432ba0](https://github.com/MONEI/MONEI-WooCommerce/commit/0432ba0))
-   Update readme ([91ac9bc](https://github.com/MONEI/MONEI-WooCommerce/commit/91ac9bc))
-   Update tested version ([6138a3a](https://github.com/MONEI/MONEI-WooCommerce/commit/6138a3a))
-   Update version for release 6.3.4 ([636bbda](https://github.com/MONEI/MONEI-WooCommerce/commit/636bbda))
-   Update version to 6.3.3 ([0e0c71a](https://github.com/MONEI/MONEI-WooCommerce/commit/0e0c71a))
-   Use central API key for PayPal method ([0132a7c](https://github.com/MONEI/MONEI-WooCommerce/commit/0132a7c))
-   Use different accountId depending on selector ([712c295](https://github.com/MONEI/MONEI-WooCommerce/commit/712c295))
-   Use empty string if API option is missing ([74d88ca](https://github.com/MONEI/MONEI-WooCommerce/commit/74d88ca))

## <small>6.3.1 (2025-04-24)</small>

-   Bail on renewal if already processing ([718bc42](https://github.com/MONEI/MONEI-WooCommerce/commit/718bc42))
-   Fix change payment method in my account ([48e2f07](https://github.com/MONEI/MONEI-WooCommerce/commit/48e2f07))
-   Fix CS ([b84f8ed](https://github.com/MONEI/MONEI-WooCommerce/commit/b84f8ed))
-   Refactor to integrate with YITH subscriptions ([d94ea68](https://github.com/MONEI/MONEI-WooCommerce/commit/d94ea68))
-   Update to release version to 6.3.0 ([790b5f6](https://github.com/MONEI/MONEI-WooCommerce/commit/790b5f6))
-   Use 2 API keys ([97fdd93](https://github.com/MONEI/MONEI-WooCommerce/commit/97fdd93))

## <small>6.2.1 (2025-04-07)</small>

-   Modify composer dependency installation ([a8082b1](https://github.com/MONEI/MONEI-WooCommerce/commit/a8082b1))
-   Update plugin version ([caf01fb](https://github.com/MONEI/MONEI-WooCommerce/commit/caf01fb))
-   Update release action to use composer no-dev ([0063b26](https://github.com/MONEI/MONEI-WooCommerce/commit/0063b26))
-   Update SDK version to V2 ([5cc7cb8](https://github.com/MONEI/MONEI-WooCommerce/commit/5cc7cb8))
-   Use ramsey/composer-install ([8927c67](https://github.com/MONEI/MONEI-WooCommerce/commit/8927c67))

## 6.2.0 (2025-02-18)

-   Add autoload and container ([eb943be](https://github.com/MONEI/MONEI-WooCommerce/commit/eb943be))
-   Add notice if gateway disabled in dashboard ([2ad3517](https://github.com/MONEI/MONEI-WooCommerce/commit/2ad3517))
-   Add PayPal in blocks ([c163d58](https://github.com/MONEI/MONEI-WooCommerce/commit/c163d58))
-   Add Requires php to readme ([51a6877](https://github.com/MONEI/MONEI-WooCommerce/commit/51a6877))
-   Add services to handle blocks creation ([c79e774](https://github.com/MONEI/MONEI-WooCommerce/commit/c79e774))
-   Add services to handle paymentmethods API call ([35174dd](https://github.com/MONEI/MONEI-WooCommerce/commit/35174dd))
-   Add wp cs standard rules and run cbf ([d54055c](https://github.com/MONEI/MONEI-WooCommerce/commit/d54055c))
-   Bail if no nonce ([c260fee](https://github.com/MONEI/MONEI-WooCommerce/commit/c260fee))
-   Button renders and closes ([f460e47](https://github.com/MONEI/MONEI-WooCommerce/commit/f460e47))
-   Check directory is string before using ([aba5560](https://github.com/MONEI/MONEI-WooCommerce/commit/aba5560))
-   Check file before including ([59af5fb](https://github.com/MONEI/MONEI-WooCommerce/commit/59af5fb))
-   Fix card message in hosted ([b4fa074](https://github.com/MONEI/MONEI-WooCommerce/commit/b4fa074))
-   Fix CS ([19d9441](https://github.com/MONEI/MONEI-WooCommerce/commit/19d9441))
-   Fix CS ([24e498c](https://github.com/MONEI/MONEI-WooCommerce/commit/24e498c))
-   Fix error when index missing ([a5a357e](https://github.com/MONEI/MONEI-WooCommerce/commit/a5a357e))
-   Fix errors ([95fb7ff](https://github.com/MONEI/MONEI-WooCommerce/commit/95fb7ff))
-   Fix errors and warnings ([f5566cc](https://github.com/MONEI/MONEI-WooCommerce/commit/f5566cc))
-   Fix icon url ([6f0299a](https://github.com/MONEI/MONEI-WooCommerce/commit/6f0299a))
-   Fix place order button locator ([1123995](https://github.com/MONEI/MONEI-WooCommerce/commit/1123995))
-   Fix template path error ([46071b0](https://github.com/MONEI/MONEI-WooCommerce/commit/46071b0))
-   Fix webhooks ([c10bb15](https://github.com/MONEI/MONEI-WooCommerce/commit/c10bb15))
-   Hide settings tab ([d58ed31](https://github.com/MONEI/MONEI-WooCommerce/commit/d58ed31))
-   Import classes ([752a907](https://github.com/MONEI/MONEI-WooCommerce/commit/752a907))
-   Load css script in admin ([f4611f9](https://github.com/MONEI/MONEI-WooCommerce/commit/f4611f9))
-   Move to src folders and standard names ([7a24a42](https://github.com/MONEI/MONEI-WooCommerce/commit/7a24a42))
-   Put review link in header ([c8e0fe6](https://github.com/MONEI/MONEI-WooCommerce/commit/c8e0fe6))
-   Remove extra links in banner ([cf50738](https://github.com/MONEI/MONEI-WooCommerce/commit/cf50738))
-   Remove includes and use classes and container ([a9c2588](https://github.com/MONEI/MONEI-WooCommerce/commit/a9c2588))
-   Show correct icon w/ apple google ([0bf61ec](https://github.com/MONEI/MONEI-WooCommerce/commit/0bf61ec))
-   Show method only if enabled ([8afcd97](https://github.com/MONEI/MONEI-WooCommerce/commit/8afcd97))
-   Update branch with cs fixes ([494ec57](https://github.com/MONEI/MONEI-WooCommerce/commit/494ec57))
-   Update changelog in dedicated file ([a719a6c](https://github.com/MONEI/MONEI-WooCommerce/commit/a719a6c))
-   Update composer to ramain in php7.4 ([31c669f](https://github.com/MONEI/MONEI-WooCommerce/commit/31c669f))
-   Update filter input ([b4741ba](https://github.com/MONEI/MONEI-WooCommerce/commit/b4741ba))
-   Update readme and changelog for release ([172b629](https://github.com/MONEI/MONEI-WooCommerce/commit/172b629))
-   Update version and changelog ([dde3109](https://github.com/MONEI/MONEI-WooCommerce/commit/dde3109))
-   Use correct locator for place order button ([abb570d](https://github.com/MONEI/MONEI-WooCommerce/commit/abb570d))

## <small>6.1.2 (2024-12-26)</small>

-   Add assets to distignore ([02644f0](https://github.com/MONEI/MONEI-WooCommerce/commit/02644f0))
-   Add changelog ([50ce762](https://github.com/MONEI/MONEI-WooCommerce/commit/50ce762))
-   Add translated strings in moneiData ([799179a](https://github.com/MONEI/MONEI-WooCommerce/commit/799179a))
-   Fix errors ([cdd5602](https://github.com/MONEI/MONEI-WooCommerce/commit/cdd5602))
-   Fix strings typo ([830cb3d](https://github.com/MONEI/MONEI-WooCommerce/commit/830cb3d))
-   Move images from assets to public ([49f8e3f](https://github.com/MONEI/MONEI-WooCommerce/commit/49f8e3f))
-   Update plugin version ([4300899](https://github.com/MONEI/MONEI-WooCommerce/commit/4300899))
-   Update readme ([0cb5441](https://github.com/MONEI/MONEI-WooCommerce/commit/0cb5441))
-   Update readme ([a1e6914](https://github.com/MONEI/MONEI-WooCommerce/commit/a1e6914))
-   Update stable tag ([1f60092](https://github.com/MONEI/MONEI-WooCommerce/commit/1f60092))
-   Update woo tested version ([bd3ed53](https://github.com/MONEI/MONEI-WooCommerce/commit/bd3ed53))
-   Update woo tested version ([6a09218](https://github.com/MONEI/MONEI-WooCommerce/commit/6a09218))

## <small>6.1.1 (2024-11-27)</small>

-   Release 6.1.0 ([c641eaf](https://github.com/MONEI/MONEI-WooCommerce/commit/c641eaf))
-   Release 6.1.1 ([1d845b8](https://github.com/MONEI/MONEI-WooCommerce/commit/1d845b8))

## 6.0.0 (2024-11-22)

-   Add an action to create build packages ([7fd452c](https://github.com/MONEI/MONEI-WooCommerce/commit/7fd452c))
-   Build assets in main release action ([a9243cf](https://github.com/MONEI/MONEI-WooCommerce/commit/a9243cf))
-   change package name to monei ([fe96779](https://github.com/MONEI/MONEI-WooCommerce/commit/fe96779))
-   Do not remove filtered before ([1195e2f](https://github.com/MONEI/MONEI-WooCommerce/commit/1195e2f))
-   Fix name in action ([16eded5](https://github.com/MONEI/MONEI-WooCommerce/commit/16eded5))
-   Remove node_modules and filtered from package and rename package ([e8d1bbb](https://github.com/MONEI/MONEI-WooCommerce/commit/e8d1bbb))
-   Update version to 6.0.0 ([3eb92f3](https://github.com/MONEI/MONEI-WooCommerce/commit/3eb92f3))

## <small>5.9.1 (2024-11-21)</small>

-   Roll back to previous version in .org ([fb33d82](https://github.com/MONEI/MONEI-WooCommerce/commit/fb33d82))

## 5.9.0 (2024-11-21)

-   Add apple/google logo and title dinamically ([5f3b864](https://github.com/MONEI/MONEI-WooCommerce/commit/5f3b864))
-   Add bizum component in classic ([698001b](https://github.com/MONEI/MONEI-WooCommerce/commit/698001b))
-   Add Bizum payment to blocks ([c587968](https://github.com/MONEI/MONEI-WooCommerce/commit/c587968))
-   Add block flag to completePayment for bizum ([f652de9](https://github.com/MONEI/MONEI-WooCommerce/commit/f652de9))
-   Add card logo in shortcode checkout ([c3d9656](https://github.com/MONEI/MONEI-WooCommerce/commit/c3d9656))
-   Add cardholder name input ([c042cf8](https://github.com/MONEI/MONEI-WooCommerce/commit/c042cf8))
-   Add cardholder name to cc payload ([758df4e](https://github.com/MONEI/MONEI-WooCommerce/commit/758df4e))
-   Add fix lint ([e5969eb](https://github.com/MONEI/MONEI-WooCommerce/commit/e5969eb))
-   Add Google/Apple payment to blocks ([2de8b4a](https://github.com/MONEI/MONEI-WooCommerce/commit/2de8b4a))
-   Add header to plugin settings ([f07a37c](https://github.com/MONEI/MONEI-WooCommerce/commit/f07a37c))
-   Add link to api key settings from payments ([f36f6f3](https://github.com/MONEI/MONEI-WooCommerce/commit/f36f6f3))
-   Add logos ([d78bd92](https://github.com/MONEI/MONEI-WooCommerce/commit/d78bd92))
-   add monei sdk in backend ([5787aec](https://github.com/MONEI/MONEI-WooCommerce/commit/5787aec))
-   Add plugin settings tab ([ad77c12](https://github.com/MONEI/MONEI-WooCommerce/commit/ad77c12))
-   Add strings to translate ([97aa498](https://github.com/MONEI/MONEI-WooCommerce/commit/97aa498))
-   Add styles to components ([54c9d7e](https://github.com/MONEI/MONEI-WooCommerce/commit/54c9d7e))
-   Add total, currency and language for bizum block ([8de2189](https://github.com/MONEI/MONEI-WooCommerce/commit/8de2189))
-   Add validation for cardholder name ([46747c5](https://github.com/MONEI/MONEI-WooCommerce/commit/46747c5))
-   Add webpack config ([7eab06d](https://github.com/MONEI/MONEI-WooCommerce/commit/7eab06d))
-   Add wp scripts to handle assets ([e1dc2ea](https://github.com/MONEI/MONEI-WooCommerce/commit/e1dc2ea))
-   Adda Cart and Checkout Blocks ([74bf032](https://github.com/MONEI/MONEI-WooCommerce/commit/74bf032))
-   Adds Null Coalescing to settings ([f36f9f4](https://github.com/MONEI/MONEI-WooCommerce/commit/f36f9f4))
-   Allows for translation of Cancelled by MONEI order note ([91da56f](https://github.com/MONEI/MONEI-WooCommerce/commit/91da56f))
-   Bail validation if card input empty ([ec6fb64](https://github.com/MONEI/MONEI-WooCommerce/commit/ec6fb64))
-   Better variable names and comments for better understanding of JS files ([5525402](https://github.com/MONEI/MONEI-WooCommerce/commit/5525402))
-   Center logo in blocks ([6ad84c7](https://github.com/MONEI/MONEI-WooCommerce/commit/6ad84c7))
-   Centralize api keys and log ([ca9c5e9](https://github.com/MONEI/MONEI-WooCommerce/commit/ca9c5e9))
-   Change version number and wc tested ([64a3386](https://github.com/MONEI/MONEI-WooCommerce/commit/64a3386))
-   Check is active on bizum ([bb3ac18](https://github.com/MONEI/MONEI-WooCommerce/commit/bb3ac18))
-   Confirm payment in client if block ([01d70e2](https://github.com/MONEI/MONEI-WooCommerce/commit/01d70e2))
-   Convert amount to cents in payment request ([d1a9736](https://github.com/MONEI/MONEI-WooCommerce/commit/d1a9736))
-   Copy apikey from cc so the update is easier ([072a638](https://github.com/MONEI/MONEI-WooCommerce/commit/072a638))
-   Create no apikey disabled notice ([4bb5de0](https://github.com/MONEI/MONEI-WooCommerce/commit/4bb5de0))
-   Default checked to "Save payment information " ([7a55a57](https://github.com/MONEI/MONEI-WooCommerce/commit/7a55a57))
-   Disable submit button if apple selected ([04d5a47](https://github.com/MONEI/MONEI-WooCommerce/commit/04d5a47))
-   Enable the button to click ([55609aa](https://github.com/MONEI/MONEI-WooCommerce/commit/55609aa))
-   Extract Google/Apple to a different component ([b0da166](https://github.com/MONEI/MONEI-WooCommerce/commit/b0da166))
-   file_get_contents() is discouraged. ([59fed6b](https://github.com/MONEI/MONEI-WooCommerce/commit/59fed6b))
-   Fix bizum component failing ([83bb470](https://github.com/MONEI/MONEI-WooCommerce/commit/83bb470))
-   Fix bug with redirection to Hosted Page ([79aa67f](https://github.com/MONEI/MONEI-WooCommerce/commit/79aa67f))
-   Fix fatal error on new install ([9c48602](https://github.com/MONEI/MONEI-WooCommerce/commit/9c48602))
-   Fix google/apple to start transaction on auth ([80c5adb](https://github.com/MONEI/MONEI-WooCommerce/commit/80c5adb))
-   Fix js lint ([827435e](https://github.com/MONEI/MONEI-WooCommerce/commit/827435e))
-   Fix js lint ([68d58c7](https://github.com/MONEI/MONEI-WooCommerce/commit/68d58c7))
-   Fixes for process_payment() ([865b494](https://github.com/MONEI/MONEI-WooCommerce/commit/865b494))
-   Follow woo to display errors ([d232405](https://github.com/MONEI/MONEI-WooCommerce/commit/d232405))
-   Follow woo to display errors ([1ae8b96](https://github.com/MONEI/MONEI-WooCommerce/commit/1ae8b96))
-   Hide bizum if not spain ([be70bdd](https://github.com/MONEI/MONEI-WooCommerce/commit/be70bdd))
-   Hide checkout saved cards ([8164170](https://github.com/MONEI/MONEI-WooCommerce/commit/8164170))
-   Improve css ([45fe4da](https://github.com/MONEI/MONEI-WooCommerce/commit/45fe4da))
-   Isolate apple logic in monei script ([2b9c5b6](https://github.com/MONEI/MONEI-WooCommerce/commit/2b9c5b6))
-   Move settings header to the left ([8605241](https://github.com/MONEI/MONEI-WooCommerce/commit/8605241))
-   Move testmode to central settings ([1546f72](https://github.com/MONEI/MONEI-WooCommerce/commit/1546f72))
-   Only allow to be active if settings correct ([f9e9a18](https://github.com/MONEI/MONEI-WooCommerce/commit/f9e9a18))
-   Pass language to components ([fe7c3b1](https://github.com/MONEI/MONEI-WooCommerce/commit/fe7c3b1))
-   Redirect to pay page on cc fail ([161fa3d](https://github.com/MONEI/MONEI-WooCommerce/commit/161fa3d))
-   Remove helper script ([ae9a0f0](https://github.com/MONEI/MONEI-WooCommerce/commit/ae9a0f0))
-   Remove helper script ([874607b](https://github.com/MONEI/MONEI-WooCommerce/commit/874607b))
-   Remove logs ([6604ef5](https://github.com/MONEI/MONEI-WooCommerce/commit/6604ef5))
-   Remove margin-bottom in request block ([b601cfe](https://github.com/MONEI/MONEI-WooCommerce/commit/b601cfe))
-   Remove unused file ([02d3517](https://github.com/MONEI/MONEI-WooCommerce/commit/02d3517))
-   Removes ', you will be redirected to MONEI" ([f7473f7](https://github.com/MONEI/MONEI-WooCommerce/commit/f7473f7))
-   Rename and update build assets ([2dbffc8](https://github.com/MONEI/MONEI-WooCommerce/commit/2dbffc8))
-   return failure to checkout ([e1942ee](https://github.com/MONEI/MONEI-WooCommerce/commit/e1942ee))
-   Return whether or not setup is required to function. ([d686e48](https://github.com/MONEI/MONEI-WooCommerce/commit/d686e48))
-   Revert "file_get_contents() is discouraged. Use wp_remote_get() for remote URLs instead." ([9692bc9](https://github.com/MONEI/MONEI-WooCommerce/commit/9692bc9))
-   Rewrite cc block script ([d5ecb0c](https://github.com/MONEI/MONEI-WooCommerce/commit/d5ecb0c))
-   Save method token also from blocks ([3da8e49](https://github.com/MONEI/MONEI-WooCommerce/commit/3da8e49))
-   Send correct paymentDetails and redirect ([9cf3a51](https://github.com/MONEI/MONEI-WooCommerce/commit/9cf3a51))
-   Show apple in separated method in classic ([fdf6050](https://github.com/MONEI/MONEI-WooCommerce/commit/fdf6050))
-   Show correct notice if apikey not found ([3094ec9](https://github.com/MONEI/MONEI-WooCommerce/commit/3094ec9))
-   Show save method selector ([7321d31](https://github.com/MONEI/MONEI-WooCommerce/commit/7321d31))
-   Upadate WC tested up to ([a90a4ee](https://github.com/MONEI/MONEI-WooCommerce/commit/a90a4ee))
-   Update assets build ([f2a379d](https://github.com/MONEI/MONEI-WooCommerce/commit/f2a379d))
-   Update checkout-monei-cc.js ([dc1d897](https://github.com/MONEI/MONEI-WooCommerce/commit/dc1d897))
-   Update class-wc-monei-ipn.php ([0cd53af](https://github.com/MONEI/MONEI-WooCommerce/commit/0cd53af))
-   Update classic checkout ([0bff922](https://github.com/MONEI/MONEI-WooCommerce/commit/0bff922))
-   update logos ([4995a92](https://github.com/MONEI/MONEI-WooCommerce/commit/4995a92))
-   Update plugin version ([25f190a](https://github.com/MONEI/MONEI-WooCommerce/commit/25f190a))
-   Update styles to follow block checkout ([7497a68](https://github.com/MONEI/MONEI-WooCommerce/commit/7497a68))
-   Update styles to follow block checkout ([6371d07](https://github.com/MONEI/MONEI-WooCommerce/commit/6371d07))
-   Updates WP & WC tested up to headers ([a262570](https://github.com/MONEI/MONEI-WooCommerce/commit/a262570))
-   Use bizum button component in blocks ([2ac2042](https://github.com/MONEI/MONEI-WooCommerce/commit/2ac2042))
-   use central api keys ([075572d](https://github.com/MONEI/MONEI-WooCommerce/commit/075572d))
-   Use central apikey or bail to cc ([a5971cf](https://github.com/MONEI/MONEI-WooCommerce/commit/a5971cf))
-   Use central debug ([85c40fa](https://github.com/MONEI/MONEI-WooCommerce/commit/85c40fa))
-   Use centralized api on cc and bizum ([cc4752d](https://github.com/MONEI/MONEI-WooCommerce/commit/cc4752d))
-   Use minified script version in public ([f4e9bca](https://github.com/MONEI/MONEI-WooCommerce/commit/f4e9bca))
-   Use the new GoogleAppleGateway only in blocks ([24c2ec0](https://github.com/MONEI/MONEI-WooCommerce/commit/24c2ec0))
-   Write Monei all uppercase ([a71ab59](https://github.com/MONEI/MONEI-WooCommerce/commit/a71ab59))
-   Chore: release 5.9.0 ([27964d2](https://github.com/MONEI/MONEI-WooCommerce/commit/27964d2))

## <small>5.8.13 (2024-08-29)</small>

-   Add composer.lock to .distignore ([a524318](https://github.com/MONEI/MONEI-WooCommerce/commit/a524318))
-   add css class to icons ([11fd278](https://github.com/MONEI/MONEI-WooCommerce/commit/11fd278))
-   Add css to frame of buttons ([12be5bf](https://github.com/MONEI/MONEI-WooCommerce/commit/12be5bf))
-   Add js observer on retry page to init field on load ([c9645fb](https://github.com/MONEI/MONEI-WooCommerce/commit/c9645fb))
-   Add js observer on retry page to init field on load ([f41297f](https://github.com/MONEI/MONEI-WooCommerce/commit/f41297f))
-   Add notice on fail, undo changes on cancel ([9e34242](https://github.com/MONEI/MONEI-WooCommerce/commit/9e34242))
-   Echo url link ([d54f881](https://github.com/MONEI/MONEI-WooCommerce/commit/d54f881))
-   Fix for #56 ([420ca38](https://github.com/MONEI/MONEI-WooCommerce/commit/420ca38)), closes [#56](https://github.com/MONEI/MONEI-WooCommerce/issues/56)
-   Fix for #56 ([3c5434b](https://github.com/MONEI/MONEI-WooCommerce/commit/3c5434b)), closes [#56](https://github.com/MONEI/MONEI-WooCommerce/issues/56)
-   Log responseBody message on cardholder validation failure ([282bc24](https://github.com/MONEI/MONEI-WooCommerce/commit/282bc24))
-   move log condition to class ([753f1f2](https://github.com/MONEI/MONEI-WooCommerce/commit/753f1f2))
-   return to pay page on failed and put to pending payment ([38ae33c](https://github.com/MONEI/MONEI-WooCommerce/commit/38ae33c))
-   update .gitignore ([67845fa](https://github.com/MONEI/MONEI-WooCommerce/commit/67845fa))
-   Update class-wc-monei-redirect-hooks.php ([ae675d3](https://github.com/MONEI/MONEI-WooCommerce/commit/ae675d3))
-   Update failed payment message ([679b8e1](https://github.com/MONEI/MONEI-WooCommerce/commit/679b8e1))
-   Update validation rule ([73999db](https://github.com/MONEI/MONEI-WooCommerce/commit/73999db))
-   Update version and tested versions ([8c3da27](https://github.com/MONEI/MONEI-WooCommerce/commit/8c3da27))
-   Update yarn pnp after first build ([edf27c1](https://github.com/MONEI/MONEI-WooCommerce/commit/edf27c1))
-   update yarn version ([09b070d](https://github.com/MONEI/MONEI-WooCommerce/commit/09b070d))
-   Use wc validation to show translated errors ([1746131](https://github.com/MONEI/MONEI-WooCommerce/commit/1746131))
-   chore: release v5.8.13 ([30b3fff](https://github.com/MONEI/MONEI-WooCommerce/commit/30b3fff))

## <small>5.8.12 (2024-06-10)</small>

-   Fix webhook validation issue ([a1a5e73](https://github.com/MONEI/MONEI-WooCommerce/commit/a1a5e73))
-   chore: release v5.8.12 ([f3063e8](https://github.com/MONEI/MONEI-WooCommerce/commit/f3063e8))

## <small>5.8.11 (2024-05-30)</small>

-   add WooCommerce HPOS compatibility ([0aa738b](https://github.com/MONEI/MONEI-WooCommerce/commit/0aa738b))
-   chore: release v5.8.11 ([efa6b4a](https://github.com/MONEI/MONEI-WooCommerce/commit/efa6b4a))

## <small>5.8.10 (2024-05-27)</small>

-   update tested up to version ([6a589ba](https://github.com/MONEI/MONEI-WooCommerce/commit/6a589ba))
-   chore: release v5.8.10 ([c0cb9bd](https://github.com/MONEI/MONEI-WooCommerce/commit/c0cb9bd))

## <small>5.8.9 (2024-05-22)</small>

-   update apple-developer-merchantid-domain-association ([edc594e](https://github.com/MONEI/MONEI-WooCommerce/commit/edc594e))
-   chore: release v5.8.9 ([c375859](https://github.com/MONEI/MONEI-WooCommerce/commit/c375859))

## <small>5.8.8 (2024-05-06)</small>

-   Fixes Partial refunds are displayed as full refunds ([c66d8e6](https://github.com/MONEI/MONEI-WooCommerce/commit/c66d8e6))
-   update changelog ([f366ad4](https://github.com/MONEI/MONEI-WooCommerce/commit/f366ad4))
-   update yarn ([e6a2f2c](https://github.com/MONEI/MONEI-WooCommerce/commit/e6a2f2c))
-   chore: release v5.8.8 ([05d065b](https://github.com/MONEI/MONEI-WooCommerce/commit/05d065b))

## <small>5.8.7 (2024-05-03)</small>

-   -   update monei-php-sdk to 2.4.0 ([d168ca5](https://github.com/MONEI/MONEI-WooCommerce/commit/d168ca5))
-   chore: release v5.8.7 ([ce755e4](https://github.com/MONEI/MONEI-WooCommerce/commit/ce755e4))

## <small>5.8.6 (2024-04-16)</small>

-   dont export files ([00d19b4](https://github.com/MONEI/MONEI-WooCommerce/commit/00d19b4))
-   dont update body description ([65b3e11](https://github.com/MONEI/MONEI-WooCommerce/commit/65b3e11))
-   ignore git folder ([b81cde3](https://github.com/MONEI/MONEI-WooCommerce/commit/b81cde3))
-   update tested up to versions ([8166e4a](https://github.com/MONEI/MONEI-WooCommerce/commit/8166e4a))
-   chore: release v5.8.6 ([3bbd858](https://github.com/MONEI/MONEI-WooCommerce/commit/3bbd858))

## <small>5.8.5 (2024-04-08)</small>

-   fix build ([531a227](https://github.com/MONEI/MONEI-WooCommerce/commit/531a227))
-   use zip action ([23b6199](https://github.com/MONEI/MONEI-WooCommerce/commit/23b6199))
-   chore: release v5.8.5 ([00ec6af](https://github.com/MONEI/MONEI-WooCommerce/commit/00ec6af))

## <small>5.8.4 (2024-04-06)</small>

-   update plugin name ([6315f11](https://github.com/MONEI/MONEI-WooCommerce/commit/6315f11))
-   chore: release v5.8.4 ([c317a3e](https://github.com/MONEI/MONEI-WooCommerce/commit/c317a3e))

## <small>5.8.3 (2024-04-06)</small>

-   create release archive ([3bb67b0](https://github.com/MONEI/MONEI-WooCommerce/commit/3bb67b0))
-   chore: release v5.8.3 ([4ad05c1](https://github.com/MONEI/MONEI-WooCommerce/commit/4ad05c1))

## <small>5.8.2 (2024-04-06)</small>

-   Ignore vendor folder ([473c322](https://github.com/MONEI/MONEI-WooCommerce/commit/473c322))
-   remove vendor folder ([cfd41a4](https://github.com/MONEI/MONEI-WooCommerce/commit/cfd41a4))
-   upgrade actions/checkout ([491a4af](https://github.com/MONEI/MONEI-WooCommerce/commit/491a4af))
-   chore: release v5.8.2 ([d62c6c9](https://github.com/MONEI/MONEI-WooCommerce/commit/d62c6c9))

## <small>5.8.1 (2024-04-05)</small>

-   fix expose_on_domain_association_request ([95b94ef](https://github.com/MONEI/MONEI-WooCommerce/commit/95b94ef))
-   chore: release v5.8.1 ([d26a74a](https://github.com/MONEI/MONEI-WooCommerce/commit/d26a74a))

## 5.8.0 (2024-04-05)

-   -   cleanup ([7eb0223](https://github.com/MONEI/MONEI-WooCommerce/commit/7eb0223))
-   add ! defined( 'ABSPATH' ) check ([a67f0e9](https://github.com/MONEI/MONEI-WooCommerce/commit/a67f0e9))
-   Change plugin name ([4bd0b4f](https://github.com/MONEI/MONEI-WooCommerce/commit/4bd0b4f))
-   escape echos ([9c651c2](https://github.com/MONEI/MONEI-WooCommerce/commit/9c651c2))
-   file_get_contents() is discouraged. Use wp_remote_get() for remote URLs instead. ([4bee441](https://github.com/MONEI/MONEI-WooCommerce/commit/4bee441))
-   fix translations ([b3aa14a](https://github.com/MONEI/MONEI-WooCommerce/commit/b3aa14a))
-   remove old vendor filed ([6abc4e0](https://github.com/MONEI/MONEI-WooCommerce/commit/6abc4e0))
-   Revert "update version to 6.0.0" ([75a0b58](https://github.com/MONEI/MONEI-WooCommerce/commit/75a0b58))
-   sanitize $\_GETs ([9ffecbb](https://github.com/MONEI/MONEI-WooCommerce/commit/9ffecbb))
-   sanitize $\_SERVERs ([34e16f9](https://github.com/MONEI/MONEI-WooCommerce/commit/34e16f9))
-   sanitize filter_inputs ([0af20e3](https://github.com/MONEI/MONEI-WooCommerce/commit/0af20e3))
-   update plugin name ([c263590](https://github.com/MONEI/MONEI-WooCommerce/commit/c263590))
-   update readme ([7f3679c](https://github.com/MONEI/MONEI-WooCommerce/commit/7f3679c))
-   update version to 6.0.0 ([dcd3d3c](https://github.com/MONEI/MONEI-WooCommerce/commit/dcd3d3c))
-   update wp_verify_nonce ([19d1040](https://github.com/MONEI/MONEI-WooCommerce/commit/19d1040))
-   chore: release v5.8.0 ([e6857b1](https://github.com/MONEI/MONEI-WooCommerce/commit/e6857b1))

## <small>5.7.2 (2024-03-20)</small>

-   add license ([cbac3af](https://github.com/MONEI/MONEI-WooCommerce/commit/cbac3af))
-   update WordPress tested up to version ([5f12044](https://github.com/MONEI/MONEI-WooCommerce/commit/5f12044))
-   chore: release v5.7.2 ([d0c56b7](https://github.com/MONEI/MONEI-WooCommerce/commit/d0c56b7))

## <small>5.7.1 (2023-12-11)</small>

-   update vendor dependencies ([200370c](https://github.com/MONEI/MONEI-WooCommerce/commit/200370c))
-   update vendor dependencies ([2863ba7](https://github.com/MONEI/MONEI-WooCommerce/commit/2863ba7))
-   chore: release v5.7.1 ([d95a22a](https://github.com/MONEI/MONEI-WooCommerce/commit/d95a22a))

## 5.7.0 (2023-11-30)

-   update dependencies ([f346f86](https://github.com/MONEI/MONEI-WooCommerce/commit/f346f86))
-   chore: release v5.7.0 ([fa33f68](https://github.com/MONEI/MONEI-WooCommerce/commit/fa33f68))

## <small>5.6.8 (2023-08-28)</small>

-   Update abstract-wc-monei-payment-gateway-hosted.php ([df1b8cd](https://github.com/MONEI/MONEI-WooCommerce/commit/df1b8cd))
-   chore: release v5.6.8 ([51ac76c](https://github.com/MONEI/MONEI-WooCommerce/commit/51ac76c))

## <small>5.6.7 (2023-01-13)</small>

-   updated versions metadata compatibility ([d9abb80](https://github.com/MONEI/MONEI-WooCommerce/commit/d9abb80))
-   chore: release v5.6.7 ([799b35f](https://github.com/MONEI/MONEI-WooCommerce/commit/799b35f))

## <small>5.6.6 (2022-03-15)</small>

-   Adding PHP requires ([58fd3bf](https://github.com/MONEI/MONEI-WooCommerce/commit/58fd3bf))
-   Bumping woo tested version ([cd5838c](https://github.com/MONEI/MONEI-WooCommerce/commit/cd5838c))
-   Upgrading monei sdk/guzzle ([2f3e845](https://github.com/MONEI/MONEI-WooCommerce/commit/2f3e845))
-   chore: release v5.6.6 ([ef2675f](https://github.com/MONEI/MONEI-WooCommerce/commit/ef2675f))

## <small>5.6.5 (2022-02-22)</small>

-   fix trailing coma ([42ffd5b](https://github.com/MONEI/MONEI-WooCommerce/commit/42ffd5b))
-   chore: release v5.6.5 ([e98c1f8](https://github.com/MONEI/MONEI-WooCommerce/commit/e98c1f8))

## <small>5.6.4 (2022-02-11)</small>

-   hiding/showing payment request button on tokenised card selection ([a5ddadf](https://github.com/MONEI/MONEI-WooCommerce/commit/a5ddadf))
-   chore: release v5.6.4 ([cd0cd30](https://github.com/MONEI/MONEI-WooCommerce/commit/cd0cd30))

## <small>5.6.3 (2022-02-04)</small>

-   adding shipping and billing info. ([9f5f04e](https://github.com/MONEI/MONEI-WooCommerce/commit/9f5f04e))
-   Bump node-fetch from 2.6.1 to 2.6.7 in /build ([e46de16](https://github.com/MONEI/MONEI-WooCommerce/commit/e46de16))
-   update readme ([aba2b1b](https://github.com/MONEI/MONEI-WooCommerce/commit/aba2b1b))
-   upgrade dependencies ([67341aa](https://github.com/MONEI/MONEI-WooCommerce/commit/67341aa))
-   chore: release v5.6.3 ([70c903d](https://github.com/MONEI/MONEI-WooCommerce/commit/70c903d))

## <small>5.6.2 (2022-01-25)</small>

-   Bug fixing for paymentRequest and Cofidis on update checkout event ([5832a06](https://github.com/MONEI/MONEI-WooCommerce/commit/5832a06))
-   updating tested up ([42fb2cf](https://github.com/MONEI/MONEI-WooCommerce/commit/42fb2cf))
-   chore: release v5.6.2 ([abfd1a0](https://github.com/MONEI/MONEI-WooCommerce/commit/abfd1a0))

## <small>5.6.1 (2022-01-12)</small>

-   fix typos ([f7f15b9](https://github.com/MONEI/MONEI-WooCommerce/commit/f7f15b9))
-   Updating readme. ([ef88921](https://github.com/MONEI/MONEI-WooCommerce/commit/ef88921))
-   chore: release v5.6.1 ([4f0cb7f](https://github.com/MONEI/MONEI-WooCommerce/commit/4f0cb7f))

## 5.6.0 (2021-12-15)

-   Adding apple verification ([c1fdf55](https://github.com/MONEI/MONEI-WooCommerce/commit/c1fdf55))
-   automatic apple domain registration ([f5894e3](https://github.com/MONEI/MONEI-WooCommerce/commit/f5894e3))
-   bugfixing ([54cf8d4](https://github.com/MONEI/MONEI-WooCommerce/commit/54cf8d4))
-   bumping monei sdk to 1.0 ([0cc70fc](https://github.com/MONEI/MONEI-WooCommerce/commit/0cc70fc))
-   bumping version ([9f93b75](https://github.com/MONEI/MONEI-WooCommerce/commit/9f93b75))
-   dont expose file if setting not active ([008a795](https://github.com/MONEI/MONEI-WooCommerce/commit/008a795))
-   fix version ([387dfb1](https://github.com/MONEI/MONEI-WooCommerce/commit/387dfb1))
-   fixing api keys problem ([fc1329a](https://github.com/MONEI/MONEI-WooCommerce/commit/fc1329a))
-   google pay ([8ef0bd5](https://github.com/MONEI/MONEI-WooCommerce/commit/8ef0bd5))
-   Updating apple pay wording ([2da6d39](https://github.com/MONEI/MONEI-WooCommerce/commit/2da6d39))
-   chore: release v5.6.0 ([45eb814](https://github.com/MONEI/MONEI-WooCommerce/commit/45eb814))

## 5.5.0 (2021-11-22)

-   adding free sing ups trial version (0 payment) ([5638cf9](https://github.com/MONEI/MONEI-WooCommerce/commit/5638cf9))
-   adding subscription payment creation ([e35c2a2](https://github.com/MONEI/MONEI-WooCommerce/commit/e35c2a2))
-   adding subscription support ([d8164ad](https://github.com/MONEI/MONEI-WooCommerce/commit/d8164ad))
-   Adding support for change payment method in subscription. Enriching payment method name for subs. ([e17355f](https://github.com/MONEI/MONEI-WooCommerce/commit/e17355f))
-   allowing multiple subscriptions ([3df5f0c](https://github.com/MONEI/MONEI-WooCommerce/commit/3df5f0c))
-   autoreplace version on build ([0508fc1](https://github.com/MONEI/MONEI-WooCommerce/commit/0508fc1))
-   bumping wc support ([aeb6c8d](https://github.com/MONEI/MONEI-WooCommerce/commit/aeb6c8d))
-   change subscription payment method ([d965a18](https://github.com/MONEI/MONEI-WooCommerce/commit/d965a18))
-   fixing bug ([bab5f2b](https://github.com/MONEI/MONEI-WooCommerce/commit/bab5f2b))
-   fixing few bugs ([099f3ca](https://github.com/MONEI/MONEI-WooCommerce/commit/099f3ca))
-   renewal payment process and retry payment process ([94fd503](https://github.com/MONEI/MONEI-WooCommerce/commit/94fd503))
-   saving sequence id on subscription payments ([f31f263](https://github.com/MONEI/MONEI-WooCommerce/commit/f31f263))
-   subscription info saved on subscription level ([aeccc44](https://github.com/MONEI/MONEI-WooCommerce/commit/aeccc44))
-   update version ([c13a481](https://github.com/MONEI/MONEI-WooCommerce/commit/c13a481))
-   updating changelog ([f933173](https://github.com/MONEI/MONEI-WooCommerce/commit/f933173))
-   chore: release v5.5.0 ([44aa3c1](https://github.com/MONEI/MONEI-WooCommerce/commit/44aa3c1))

## 5.4.0 (2021-10-13)

-   75 and 1000 included ([a6aa160](https://github.com/MONEI/MONEI-WooCommerce/commit/a6aa160))
-   Adding custom user agent to api request ([0657f2e](https://github.com/MONEI/MONEI-WooCommerce/commit/0657f2e))
-   Adding pre auth to cofidis and paypal ([edcb14c](https://github.com/MONEI/MONEI-WooCommerce/commit/edcb14c))
-   adding preauth to hosted methods ([ae66d22](https://github.com/MONEI/MONEI-WooCommerce/commit/ae66d22))
-   bumping sdk to 0.1.19 ([65246ac](https://github.com/MONEI/MONEI-WooCommerce/commit/65246ac))
-   Bumping version ([4662919](https://github.com/MONEI/MONEI-WooCommerce/commit/4662919))
-   changing order description name ([2dadc48](https://github.com/MONEI/MONEI-WooCommerce/commit/2dadc48))
-   cleaning old methods ([d4cac70](https://github.com/MONEI/MONEI-WooCommerce/commit/d4cac70))
-   cleanup of not used payment methods settings ([a7b687d](https://github.com/MONEI/MONEI-WooCommerce/commit/a7b687d))
-   click to pay integration ([b6d1bf9](https://github.com/MONEI/MONEI-WooCommerce/commit/b6d1bf9))
-   cofidis and monei logo width ([ca3c596](https://github.com/MONEI/MONEI-WooCommerce/commit/ca3c596))
-   cofidis js enqueue variable conflict ([a6c77ad](https://github.com/MONEI/MONEI-WooCommerce/commit/a6c77ad))
-   cofidis tunning ([8d2b9d8](https://github.com/MONEI/MONEI-WooCommerce/commit/8d2b9d8))
-   fix version ([036d8f4](https://github.com/MONEI/MONEI-WooCommerce/commit/036d8f4))
-   fixing bug for manual capture payments ([9b3e615](https://github.com/MONEI/MONEI-WooCommerce/commit/9b3e615))
-   implementing cofidis payment gatewat ([05cc72f](https://github.com/MONEI/MONEI-WooCommerce/commit/05cc72f))
-   pre auth for all monei methods ([ce7f5ce](https://github.com/MONEI/MONEI-WooCommerce/commit/ce7f5ce))
-   reformating code ([8909246](https://github.com/MONEI/MONEI-WooCommerce/commit/8909246))
-   removing clicktopay ([845a459](https://github.com/MONEI/MONEI-WooCommerce/commit/845a459))
-   update composer ([b42f7e5](https://github.com/MONEI/MONEI-WooCommerce/commit/b42f7e5))
-   Updating readme ([c4ec0bc](https://github.com/MONEI/MONEI-WooCommerce/commit/c4ec0bc))
-   widget logic working right. ([70fb569](https://github.com/MONEI/MONEI-WooCommerce/commit/70fb569))
-   chore: release v5.4.0 ([28ca6f1](https://github.com/MONEI/MONEI-WooCommerce/commit/28ca6f1))

## <small>5.3.1 (2021-10-04)</small>

-   bump version ([a6a65a2](https://github.com/MONEI/MONEI-WooCommerce/commit/a6a65a2))
-   update hooks ([29d26b6](https://github.com/MONEI/MONEI-WooCommerce/commit/29d26b6))
-   chore: release v5.3.1 ([70d5298](https://github.com/MONEI/MONEI-WooCommerce/commit/70d5298))

## 5.3.0 (2021-10-04)

-   update hooks ([469c7b4](https://github.com/MONEI/MONEI-WooCommerce/commit/469c7b4))
-   update hooks ([deabcc9](https://github.com/MONEI/MONEI-WooCommerce/commit/deabcc9))
-   update hooks ([20241de](https://github.com/MONEI/MONEI-WooCommerce/commit/20241de))
-   update hooks ([d0c0795](https://github.com/MONEI/MONEI-WooCommerce/commit/d0c0795))
-   update readme.txt ([369ded9](https://github.com/MONEI/MONEI-WooCommerce/commit/369ded9))
-   chore: release v5.3.0 ([6faa01e](https://github.com/MONEI/MONEI-WooCommerce/commit/6faa01e))

## <small>5.2.5 (2021-10-04)</small>

-   downgrade release-it ([dc0b48e](https://github.com/MONEI/MONEI-WooCommerce/commit/dc0b48e))
-   downgrade release-it ([77443b2](https://github.com/MONEI/MONEI-WooCommerce/commit/77443b2))
-   update hook ([96f5bc0](https://github.com/MONEI/MONEI-WooCommerce/commit/96f5bc0))
-   chore: release v5.2.5 ([da836c8](https://github.com/MONEI/MONEI-WooCommerce/commit/da836c8))

## <small>5.2.4 (2021-10-04)</small>

-   remove minified version ([b1ba844](https://github.com/MONEI/MONEI-WooCommerce/commit/b1ba844))
-   update hook ([d16de80](https://github.com/MONEI/MONEI-WooCommerce/commit/d16de80))
-   update version ([d1973c5](https://github.com/MONEI/MONEI-WooCommerce/commit/d1973c5))
-   use after init hook ([b2a0860](https://github.com/MONEI/MONEI-WooCommerce/commit/b2a0860))
-   chore: release v5.2.4 ([e26a5cb](https://github.com/MONEI/MONEI-WooCommerce/commit/e26a5cb))

## <small>5.2.3 (2021-10-04)</small>

-   add build script ([bbf5c68](https://github.com/MONEI/MONEI-WooCommerce/commit/bbf5c68))
-   add hooks ([83e9cc7](https://github.com/MONEI/MONEI-WooCommerce/commit/83e9cc7))
-   changes css ([45a462e](https://github.com/MONEI/MONEI-WooCommerce/commit/45a462e))
-   fixing confirm payment bug usage case ([e26efc2](https://github.com/MONEI/MONEI-WooCommerce/commit/e26efc2))
-   fixing container bug ([eb1905f](https://github.com/MONEI/MONEI-WooCommerce/commit/eb1905f))
-   update readme ([532e16b](https://github.com/MONEI/MONEI-WooCommerce/commit/532e16b))
-   chore: release v5.2.3 ([e6f6c6f](https://github.com/MONEI/MONEI-WooCommerce/commit/e6f6c6f))

## <small>5.2.2 (2021-10-04)</small>

-   remove type declaration for bootstrap80.php ([4adbf31](https://github.com/MONEI/MONEI-WooCommerce/commit/4adbf31))
-   chore: release v5.2.2 ([02744be](https://github.com/MONEI/MONEI-WooCommerce/commit/02744be))

## <small>5.2.1 (2021-10-04)</small>

-   remove type declaration for bootstrap80.php ([c8c225e](https://github.com/MONEI/MONEI-WooCommerce/commit/c8c225e))
-   upgrade dependencies ([75dbff3](https://github.com/MONEI/MONEI-WooCommerce/commit/75dbff3))
-   chore: release v5.2.1 ([0a50df2](https://github.com/MONEI/MONEI-WooCommerce/commit/0a50df2))

## 5.2.0 (2021-10-04)

-   2 steps payment ([5e7f4fe](https://github.com/MONEI/MONEI-WooCommerce/commit/5e7f4fe))
-   Adding checks on saving settings to see if all data available. ([550b2b6](https://github.com/MONEI/MONEI-WooCommerce/commit/550b2b6))
-   Adding general CC class ([f919374](https://github.com/MONEI/MONEI-WooCommerce/commit/f919374))
-   adding minified version ([b75afae](https://github.com/MONEI/MONEI-WooCommerce/commit/b75afae))
-   adding support to add payment method ([d7b8f59](https://github.com/MONEI/MONEI-WooCommerce/commit/d7b8f59))
-   bug is_monei_saved_token_selected ([8c9b869](https://github.com/MONEI/MONEI-WooCommerce/commit/8c9b869))
-   bumping monei sdk ([bd4f77b](https://github.com/MONEI/MONEI-WooCommerce/commit/bd4f77b))
-   bumping version ([a015897](https://github.com/MONEI/MONEI-WooCommerce/commit/a015897))
-   bumping version sdk 0.1.16 ([ca9a7b9](https://github.com/MONEI/MONEI-WooCommerce/commit/ca9a7b9))
-   do not export github folder ([894cd40](https://github.com/MONEI/MONEI-WooCommerce/commit/894cd40))
-   fixing add payment method with component card ([5c14b9d](https://github.com/MONEI/MONEI-WooCommerce/commit/5c14b9d))
-   fixing bug in monei_token_exists ([10a2369](https://github.com/MONEI/MONEI-WooCommerce/commit/10a2369))
-   fixing bug on add payment cards when operation is a failure ([0f2280f](https://github.com/MONEI/MONEI-WooCommerce/commit/0f2280f))
-   fixing bug to tokenise card on its own payment method. ([6d8fbb6](https://github.com/MONEI/MONEI-WooCommerce/commit/6d8fbb6))
-   fixing bug with tokenised cards, assigning to the right cc provider. ([6263299](https://github.com/MONEI/MONEI-WooCommerce/commit/6263299))
-   fixing checkout js problems and my account add card issue. ([8cc8162](https://github.com/MONEI/MONEI-WooCommerce/commit/8cc8162))
-   improving styling ([6ef35de](https://github.com/MONEI/MONEI-WooCommerce/commit/6ef35de))
-   making compatible hosted and component within same class. ([becc65c](https://github.com/MONEI/MONEI-WooCommerce/commit/becc65c))
-   Payment Token and submit ([323a15b](https://github.com/MONEI/MONEI-WooCommerce/commit/323a15b))
-   payment with tokenised card in checkout screen. ([c8a3f84](https://github.com/MONEI/MONEI-WooCommerce/commit/c8a3f84))
-   removing warnings ([e8d7601](https://github.com/MONEI/MONEI-WooCommerce/commit/e8d7601))
-   sdk ([11bdd1c](https://github.com/MONEI/MONEI-WooCommerce/commit/11bdd1c))
-   solving bugs, missing cardname, missing on saved cc, initialize crd ([fcc778c](https://github.com/MONEI/MONEI-WooCommerce/commit/fcc778c))
-   support to add payment method ([20cea64](https://github.com/MONEI/MONEI-WooCommerce/commit/20cea64))
-   update stable tag ([716fac8](https://github.com/MONEI/MONEI-WooCommerce/commit/716fac8))
-   updated styles and bumped version to 5.2 ([2dd306d](https://github.com/MONEI/MONEI-WooCommerce/commit/2dd306d))
-   updating styling ([d6ba7c4](https://github.com/MONEI/MONEI-WooCommerce/commit/d6ba7c4))
-   chore: release v5.2.0 ([262b5ed](https://github.com/MONEI/MONEI-WooCommerce/commit/262b5ed))

## <small>5.1.2 (2021-07-28)</small>

-   configure automatic releases ([be2ee90](https://github.com/MONEI/MONEI-WooCommerce/commit/be2ee90))
-   chore: release v5.1.2 ([9bfcd7d](https://github.com/MONEI/MONEI-WooCommerce/commit/9bfcd7d))

## <small>5.1.1 (2021-07-28)</small>

-   update stable tag ([47783fc](https://github.com/MONEI/MONEI-WooCommerce/commit/47783fc))

## 5.1.0 (2021-07-28)

-   -   check if WooCommerce plugin is activated ([5d7b61c](https://github.com/MONEI/MONEI-WooCommerce/commit/5d7b61c))
-   -   decode secret token to get channel credentials ([53dae33](https://github.com/MONEI/MONEI-WooCommerce/commit/53dae33))
-   -   document code ([6bff421](https://github.com/MONEI/MONEI-WooCommerce/commit/6bff421))
-   -   move api methods to a separate class ([f376cfb](https://github.com/MONEI/MONEI-WooCommerce/commit/f376cfb))
-   -   refactor all public methods to be uniquely namespaced ([4e5f5a9](https://github.com/MONEI/MONEI-WooCommerce/commit/4e5f5a9))
-   -   refactor callback logic to use our endpoint ([b479f5f](https://github.com/MONEI/MONEI-WooCommerce/commit/b479f5f))
-   -   replace payon wiget with monei widget ([17bb89d](https://github.com/MONEI/MONEI-WooCommerce/commit/17bb89d))
-   -   save monei transaction status in order ([93b5001](https://github.com/MONEI/MONEI-WooCommerce/commit/93b5001))
-   -   support basic configurations ([5025616](https://github.com/MONEI/MONEI-WooCommerce/commit/5025616))
-   adapting bizum settings ([9b7c4ed](https://github.com/MONEI/MONEI-WooCommerce/commit/9b7c4ed))
-   Add file via upload ([6fac72e](https://github.com/MONEI/MONEI-WooCommerce/commit/6fac72e))
-   add monei logo to the repo ([6d907ce](https://github.com/MONEI/MONEI-WooCommerce/commit/6d907ce))
-   add paypal, bitocin, alipay to payment methods ([f6cb3f1](https://github.com/MONEI/MONEI-WooCommerce/commit/f6cb3f1))
-   add readme.txt ([d47c98e](https://github.com/MONEI/MONEI-WooCommerce/commit/d47c98e))
-   Added refunds. ([5006311](https://github.com/MONEI/MONEI-WooCommerce/commit/5006311))
-   adding action to ipn failure ([2916a19](https://github.com/MONEI/MONEI-WooCommerce/commit/2916a19))
-   Adding basic API SDK wrapper ([0ff57c0](https://github.com/MONEI/MONEI-WooCommerce/commit/0ff57c0))
-   Adding custom logger wrapper ([2fe3c52](https://github.com/MONEI/MONEI-WooCommerce/commit/2fe3c52))
-   adding empty bizum class ([538bca0](https://github.com/MONEI/MONEI-WooCommerce/commit/538bca0))
-   adding new core functions ([1bf26a0](https://github.com/MONEI/MONEI-WooCommerce/commit/1bf26a0))
-   Adding some docs ([6f1d322](https://github.com/MONEI/MONEI-WooCommerce/commit/6f1d322))
-   Adding tokenisation to checkout ([f3ad25c](https://github.com/MONEI/MONEI-WooCommerce/commit/f3ad25c))
-   Adding tokenisation to checkout form ([316db95](https://github.com/MONEI/MONEI-WooCommerce/commit/316db95))
-   Adding wordpress readme.txt ([3d21c40](https://github.com/MONEI/MONEI-WooCommerce/commit/3d21c40))
-   assents ([ec382e4](https://github.com/MONEI/MONEI-WooCommerce/commit/ec382e4))
-   AUTH + IPN ([cc56c06](https://github.com/MONEI/MONEI-WooCommerce/commit/cc56c06))
-   bumping v ([a982f16](https://github.com/MONEI/MONEI-WooCommerce/commit/a982f16))
-   cancel pre-auth orders. ([374da8e](https://github.com/MONEI/MONEI-WooCommerce/commit/374da8e))
-   capture payments ([b3459eb](https://github.com/MONEI/MONEI-WooCommerce/commit/b3459eb))
-   changing order status when refunded. ([a7e05c2](https://github.com/MONEI/MONEI-WooCommerce/commit/a7e05c2))
-   changing redirect filename ([cc8cc23](https://github.com/MONEI/MONEI-WooCommerce/commit/cc8cc23))
-   cleanup ([3ab1e18](https://github.com/MONEI/MONEI-WooCommerce/commit/3ab1e18))
-   components not available yet. ([bafd4db](https://github.com/MONEI/MONEI-WooCommerce/commit/bafd4db))
-   Create main.yml ([bd5a978](https://github.com/MONEI/MONEI-WooCommerce/commit/bd5a978))
-   Creating new foundation for the plugin. ([568cc01](https://github.com/MONEI/MONEI-WooCommerce/commit/568cc01))
-   Delete .DS_Store ([4a548b9](https://github.com/MONEI/MONEI-WooCommerce/commit/4a548b9))
-   Delete .DS_Store ([7d09a15](https://github.com/MONEI/MONEI-WooCommerce/commit/7d09a15))
-   Delete .DS_Store ([3b56c3f](https://github.com/MONEI/MONEI-WooCommerce/commit/3b56c3f))
-   Delete redsys.png ([0659238](https://github.com/MONEI/MONEI-WooCommerce/commit/0659238))
-   first commit to credit card component ([e482e7d](https://github.com/MONEI/MONEI-WooCommerce/commit/e482e7d))
-   first revision after testing. ([f974cb5](https://github.com/MONEI/MONEI-WooCommerce/commit/f974cb5))
-   fix action typo ([5a95956](https://github.com/MONEI/MONEI-WooCommerce/commit/5a95956))
-   fix param typo ([07a9d7c](https://github.com/MONEI/MONEI-WooCommerce/commit/07a9d7c))
-   fix settings link ([5e4fb6d](https://github.com/MONEI/MONEI-WooCommerce/commit/5e4fb6d))
-   fixing logging file name ([2adff74](https://github.com/MONEI/MONEI-WooCommerce/commit/2adff74))
-   fixing typo ([1597343](https://github.com/MONEI/MONEI-WooCommerce/commit/1597343))
-   generate a dynamic link to the transaction in admin view ([1497eed](https://github.com/MONEI/MONEI-WooCommerce/commit/1497eed))
-   get test_mode from decoded token ([2a2a5d3](https://github.com/MONEI/MONEI-WooCommerce/commit/2a2a5d3))
-   handle failUrl from monei. ([fb565fc](https://github.com/MONEI/MONEI-WooCommerce/commit/fb565fc))
-   Including IPN class to handle callbacks from Monei ([7e139fa](https://github.com/MONEI/MONEI-WooCommerce/commit/7e139fa))
-   indentation ([96ebd26](https://github.com/MONEI/MONEI-WooCommerce/commit/96ebd26))
-   Initial commit ([d209425](https://github.com/MONEI/MONEI-WooCommerce/commit/d209425))
-   js errors done right. ([e84a098](https://github.com/MONEI/MONEI-WooCommerce/commit/e84a098))
-   minor fixes and code cleanup ([a1d81b6](https://github.com/MONEI/MONEI-WooCommerce/commit/a1d81b6))
-   more bizum ([12a3201](https://github.com/MONEI/MONEI-WooCommerce/commit/12a3201))
-   more refactor ([5faddfc](https://github.com/MONEI/MONEI-WooCommerce/commit/5faddfc))
-   on monei selected, trigger init ([5832539](https://github.com/MONEI/MONEI-WooCommerce/commit/5832539))
-   on user action back to store, we shouldn't cancel, rather redirect them to checkout page. ([77e2141](https://github.com/MONEI/MONEI-WooCommerce/commit/77e2141))
-   order on-hold on auth ([84212f0](https://github.com/MONEI/MONEI-WooCommerce/commit/84212f0))
-   pass wp locale to widget ([50f5303](https://github.com/MONEI/MONEI-WooCommerce/commit/50f5303))
-   password not longer used. ([2028088](https://github.com/MONEI/MONEI-WooCommerce/commit/2028088))
-   paypal payment method ([46c3968](https://github.com/MONEI/MONEI-WooCommerce/commit/46c3968))
-   plugin ([784b568](https://github.com/MONEI/MONEI-WooCommerce/commit/784b568))
-   provide shipping address ([5a9e5e7](https://github.com/MONEI/MONEI-WooCommerce/commit/5a9e5e7))
-   refactor to hosted payment methods. ([6ddd6db](https://github.com/MONEI/MONEI-WooCommerce/commit/6ddd6db))
-   refactoring gateway constructor, removing unused functionality ([914832b](https://github.com/MONEI/MONEI-WooCommerce/commit/914832b))
-   refactoring on valid IPN ([0e16c9d](https://github.com/MONEI/MONEI-WooCommerce/commit/0e16c9d))
-   refactoring process payment. ([9a1e8d1](https://github.com/MONEI/MONEI-WooCommerce/commit/9a1e8d1))
-   refunds done right. ([2a0114b](https://github.com/MONEI/MONEI-WooCommerce/commit/2a0114b))
-   remove type annotations ([ffa7a0e](https://github.com/MONEI/MONEI-WooCommerce/commit/ffa7a0e))
-   removed unnecessary metadata ([e6d36bd](https://github.com/MONEI/MONEI-WooCommerce/commit/e6d36bd))
-   rename decode => woo_monei_decode_token ([8c390e6](https://github.com/MONEI/MONEI-WooCommerce/commit/8c390e6))
-   rename not allowed function names ([fb409d7](https://github.com/MONEI/MONEI-WooCommerce/commit/fb409d7))
-   replace monei.net -> monei.com ([cd376cd](https://github.com/MONEI/MONEI-WooCommerce/commit/cd376cd))
-   replace money logo ([f565662](https://github.com/MONEI/MONEI-WooCommerce/commit/f565662))
-   Revert ([7f005fa](https://github.com/MONEI/MONEI-WooCommerce/commit/7f005fa))
-   saving expiration date ([1416c2b](https://github.com/MONEI/MONEI-WooCommerce/commit/1416c2b))
-   sending payment method as card ([61670c9](https://github.com/MONEI/MONEI-WooCommerce/commit/61670c9))
-   show ssl error only on monei settings page ([50832ce](https://github.com/MONEI/MONEI-WooCommerce/commit/50832ce))
-   some cleanup ([1156edb](https://github.com/MONEI/MONEI-WooCommerce/commit/1156edb))
-   some extra refactor en payment gateway ([47e0a4a](https://github.com/MONEI/MONEI-WooCommerce/commit/47e0a4a))
-   some refactoring ([5620321](https://github.com/MONEI/MONEI-WooCommerce/commit/5620321))
-   support most of presentational parameters ([b8c191b](https://github.com/MONEI/MONEI-WooCommerce/commit/b8c191b))
-   tabs ([7def901](https://github.com/MONEI/MONEI-WooCommerce/commit/7def901))
-   Tokenisation support for "add card" on profile. ([4220318](https://github.com/MONEI/MONEI-WooCommerce/commit/4220318))
-   Update ([e255552](https://github.com/MONEI/MONEI-WooCommerce/commit/e255552))
-   update copy ([80c9edd](https://github.com/MONEI/MONEI-WooCommerce/commit/80c9edd))
-   update copy ([6a0b599](https://github.com/MONEI/MONEI-WooCommerce/commit/6a0b599))
-   update copy ([243f18e](https://github.com/MONEI/MONEI-WooCommerce/commit/243f18e))
-   Update main.yml ([499bb3f](https://github.com/MONEI/MONEI-WooCommerce/commit/499bb3f))
-   Update main.yml ([b9b32fd](https://github.com/MONEI/MONEI-WooCommerce/commit/b9b32fd))
-   Update main.yml ([b765061](https://github.com/MONEI/MONEI-WooCommerce/commit/b765061))
-   Update module ([dc63a73](https://github.com/MONEI/MONEI-WooCommerce/commit/dc63a73))
-   update readme ([9a0944a](https://github.com/MONEI/MONEI-WooCommerce/commit/9a0944a))
-   update readme ([1abd27a](https://github.com/MONEI/MONEI-WooCommerce/commit/1abd27a))
-   update readme ([ee09f85](https://github.com/MONEI/MONEI-WooCommerce/commit/ee09f85))
-   update readme ([d32f16a](https://github.com/MONEI/MONEI-WooCommerce/commit/d32f16a))
-   Update readme ([f2d88a8](https://github.com/MONEI/MONEI-WooCommerce/commit/f2d88a8))
-   Update readme ([0ccce57](https://github.com/MONEI/MONEI-WooCommerce/commit/0ccce57))
-   Update Readme ([5583e03](https://github.com/MONEI/MONEI-WooCommerce/commit/5583e03))
-   Update README.md ([19ab018](https://github.com/MONEI/MONEI-WooCommerce/commit/19ab018))
-   Update README.md ([9812a11](https://github.com/MONEI/MONEI-WooCommerce/commit/9812a11))
-   Update README.md ([073b1e7](https://github.com/MONEI/MONEI-WooCommerce/commit/073b1e7))
-   Update README.md ([6e216f4](https://github.com/MONEI/MONEI-WooCommerce/commit/6e216f4))
-   update stable tag ([3c64e5a](https://github.com/MONEI/MONEI-WooCommerce/commit/3c64e5a))
-   update version ([941093b](https://github.com/MONEI/MONEI-WooCommerce/commit/941093b))
-   updating php sdk ([edfe873](https://github.com/MONEI/MONEI-WooCommerce/commit/edfe873))
-   use chosen.js to make brands selection user friendly ([85d9a1e](https://github.com/MONEI/MONEI-WooCommerce/commit/85d9a1e))
-   Version ([e46553a](https://github.com/MONEI/MONEI-WooCommerce/commit/e46553a))
-   Version 2.0.0 ([87c48f7](https://github.com/MONEI/MONEI-WooCommerce/commit/87c48f7))
-   Version 2.1 ([b8de90d](https://github.com/MONEI/MONEI-WooCommerce/commit/b8de90d))
-   Version 3.0 ([9906102](https://github.com/MONEI/MONEI-WooCommerce/commit/9906102))
-   Version 4.2.1 ([933186f](https://github.com/MONEI/MONEI-WooCommerce/commit/933186f))
