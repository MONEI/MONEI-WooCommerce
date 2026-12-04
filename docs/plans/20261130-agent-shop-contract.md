# MONEI agent shop contract (v1.1)

One contract for the WooCommerce, PrestaShop and Magento plugins. Each plugin plan copies this file without changes. A change gets a new version number and goes to all three plugins.

## Changelog

- v1.1 (2026-12-04). Defines the quote totals arithmetic. No field changes.
- v1 (2026-11-30). First version.

## Scope

The plugin registers the AgentShop, answers signed quote and order calls, and serves a public product feed. The shop software owns product IDs, prices, tax, shipping and stock. MONEI hosts the UCP checkout and stores the AgentCheckout.

The plugin creates the payment. MONEI confirms card payments with the agent token. Creating a Bizum payment sends the push. The existing payment callback pays the shop order.

OpenAI uses the feed for discovery. Checkout runs in ChatGPT's browser on the shop's normal checkout.

## Registration

1. Call public `GET /v1/agent-shops/availability` without a key before showing "Sell through AI agents". Show the toggle only on HTTP 200. HTTP 404 hides the toggle and the reconnect prompt.
2. When the merchant turns the toggle on, call `PUT /v1/agent-shops/self` with the integration key for that mode. The key needs `agentShops:write`. Send `{installPrefix, enabled: true}`. Keep the returned `agentShopId` for request verification and the `profileUrl` for the merchant. The response also carries `enabled`.
3. After a key switch, re-register once per switched mode with its new integration key while agent sales are enabled. Re-register outside the Apple Pay guard. Retry a failed re-registration on admin page load and on the shop software's cron until it succeeds. MONEI signs with the registered key until then.
4. When the merchant turns the toggle off or uses Disconnect, send `{installPrefix, enabled: false}` to the same route for each affected registration. On Disconnect, send it before clearing the integration key.
5. On HTTP 401 or 403 from the registration route, show "Reconnect with MONEI".

MONEI takes the host and integration from the integration key. It takes the mode from the key's account. The AgentShop identity is the host, install prefix and mode. A reconnect to the same account keeps the AgentShop ID and profile URL. A disabled AgentShop's profile returns 404.

On the dev stack, use the dev broker for Connect with MONEI. Send the SDK health check, registration, payment create and payment fetch to `https://api.monei-dev.com/v1`.

Use the storefront base path as `installPrefix`. Use the empty string for the root. For a subdirectory, start with `/`, remove the trailing slash and use only ASCII letters, digits, slash, underscore, period and hyphen. MONEI rejects `..`, double slashes and IP-literal hosts.

| Shop software | Key-switch hook                                                                     |
| ------------- | ----------------------------------------------------------------------------------- |
| WooCommerce   | `src/Settings/ConnectHandler.php::after_switch`, before the Apple Pay guard.        |
| PrestaShop    | `monei.php::afterConnectSwitch`, before the Apple Pay early return.                 |
| Magento       | `Service/Connect/ConnectService.php::afterSwitch`, outside the Apple Pay host loop. |

## Routes and signature rules

MONEI sends a JSON POST to `https://{key host}{installPrefix}{pinned suffix}`. The URL must stay on HTTPS and on the key's host. MONEI pins a resolved public IP for each call and follows zero redirects. The wall-clock limit is 5 seconds for a quote and 40 seconds for an order. Response bodies have a 256 KB cap. Get can replay an order to read the paid order with a 5-second timeout, at most once per 30 seconds per AgentCheckout.

| Shop software | Quote suffix                                              | Order suffix                                              | Feed suffix                                              |
| ------------- | --------------------------------------------------------- | --------------------------------------------------------- | -------------------------------------------------------- |
| WooCommerce   | `/?wc-api=monei_agent_quote`                              | `/?wc-api=monei_agent_order`                              | `/?wc-api=monei_agent_feed`                              |
| PrestaShop    | `/index.php?fc=module&module=monei&controller=agentquote` | `/index.php?fc=module&module=monei&controller=agentorder` | `/index.php?fc=module&module=monei&controller=agentfeed` |
| Magento       | `/monei/agent/quote/`                                     | `/monei/agent/order/`                                     | `/monei/agent/feed/`                                     |

Use WooCommerce's `woocommerce_api_` actions so plain permalinks work. Use the pinned PrestaShop routes with friendly URLs off. Keep the pinned queries separate from the path when building the WooCommerce and PrestaShop URLs. Generate the Magento base URL for the store view. Include the store code and `index.php` in the registered prefix whenever the generated URL includes them. Verify direct signed POSTs with the store code enabled.

MONEI signs the raw body with `signatureHeader(body, {v2: [secret]})`. Use the `MONEI-Signature` header and the current integration key's nonempty `signingSecret`. Pass the original body bytes, header and explicit secret to the PHP SDK's `MoneiClient::verifySignature`. Require a valid `v2` signature. Refuse missing or invalid signatures and missing secrets.

Check the signed `t` as a Unix timestamp in seconds. Refuse a missing or invalid `t`, or one older than 5 minutes. The SDK checks the signature and the plugin checks the age. Require `type: "agent.quote"` on the quote route and `type: "agent.order"` on the order route. Require the registered `agentShopId` for the installation and mode. Verify these checks before doing quote or order work.

### Fixed signature vector

Use this test-only secret and freeze the clock at `t` for the test.

- Secret `mksec_agent_shop_contract_test`
- `t` is `1796040000`

Use this exact UTF-8 body as one line, with no trailing newline.

```json
{
  "type": "agent.quote",
  "mode": "test",
  "agentShopId": "00000000-0000-4000-8000-000000000001",
  "agentCheckoutId": "ucs_contract_test",
  "lines": [{"id": "sku-café", "quantity": 1}],
  "currency": "EUR"
}
```

```text
MONEI-Signature: t=1796040000,v2=f65d31cc049dbc2628ef7cba521cd8218f9fbb2c0f68aeb4aba96e985a012106
```

Common's TypeScript `signatureHeader` in `src/utils/api.ts` produced this header with the clock frozen. The PHP SDK 2.18.3 accepted the same raw body, header and secret with `MoneiClient::verifySignature` in PHP 8.4. Both checks passed.

## Quote and order fields

Both signed requests carry `type`, `mode` (`test` or `live`), `agentShopId` and `agentCheckoutId`. Only the order request carries the integer `attempt`. The shop calls use integer amounts in the currency's minor units. A question mark marks an optional field.

### `agent.quote`

- Request `{lines: [{id, quantity}], currency, shippingAddress?, selectedShipping?}` in addition to the signed fields above. Use the shop's purchasable item ID for `id` and the shipping option ID for `selectedShipping`.
- Response `{lines: [{id, title, quantity, unitAmount, amountTax, amountTotal}], shippingOptions: [{id, title, amount}], totals: {subtotal, tax, shipping, total}, currency, messages: [{code, lineId?}]}`.
- Quote message codes are `out_of_stock`, `not_found`, `price_changed` and `no_shipping`. Use `lineId` when the message applies to one item.

Recalculate against current shop data on every quote. The amounts must add up to the totals by these rules (the same split as UCP totals). MONEI returns a recoverable error if they fail that check.

1. A line's `amountTotal` is its tax-inclusive total as the shop rounds it, and `amountTax` is its tax. The line net is `amountTotal - amountTax`. `unitAmount` is for display only: MONEI never checks `unitAmount × quantity`, because shops round the line net, not the unit.
2. Each `shippingOptions[].amount` is net of tax.
3. `totals.subtotal` = the sum of the line nets.
4. `totals.shipping` = the selected option's `amount`, or `0` when there is none.
5. `totals.tax` = the sum of the lines' `amountTax` plus the shipping tax. It is at least the sum of the lines' `amountTax`.
6. `totals.total` = `subtotal + shipping + tax`. This is the amount the order step charges.

### `agent.order`

Take the quote request fields and add the following.

| Field             | Value                                                                                             |
| ----------------- | ------------------------------------------------------------------------------------------------- |
| `buyer`           | `{email, name, phone?}` for the guest checkout.                                                   |
| `billingAddress?` | The buyer's billing address when supplied.                                                        |
| `expectedTotal`   | The total MONEI last returned to the agent and accepted at Complete, in the request's `currency`. |
| `sessionId?`      | The MONEI-derived `ucp_…` session ID for card.                                                    |
| `bizumPhone?`     | The phone number for a Bizum push.                                                                |
| `submitBefore`    | The Unix timestamp in seconds for `attemptStartedAt` plus 5 minutes.                              |

Use the UCP v2026-08-25 postal address object for `shippingAddress` and `billingAddress`. Its fields are `street_address`, `extended_address`, `address_locality`, `address_region`, `address_country`, `postal_code`, `first_name`, `last_name` and `phone_number`. [Postal address schema](https://github.com/Universal-Commerce-Protocol/ucp/blob/v2026-08-25/source/schemas/common/types/postal_address.json)

The success response is `{paymentId, amount, currency, orderRef, orderUrl?, orderPaid?}`. Use the MONEI payment ID for `paymentId` and the value sent as the MONEI `orderId` for `orderRef`. The amount and currency describe the payment.

After payment success, the same call returns the same payment ID and reference. Once the shop order exists, return its paid status as the boolean `orderPaid` and its order page as `orderUrl` where the shop software has one. PrestaShop creates the order from the cart in the callback. Once that order exists, it returns the guest order-tracking page as `orderUrl` (`Link::getPageLink('guest-tracking', true, null, ['order_reference' => …, 'email' => …])`). Every shop software must return `orderUrl` with a paid order, because UCP `completed` requires `permalink_url`. MONEI waits for a paid shop order and its `orderUrl` before it sends UCP completion.

## Order rules

1. Use one guest order or cart per `agentCheckoutId`. Reuse it across attempts and keep `orderRef` stable. Use the MONEI gateway for the requested instrument. WooCommerce's callback can silently ignore an order on another gateway.
2. Reserve `(agentCheckoutId, attempt)` under a unique database key before create. Persist `orderRef` with that reservation so concurrent requests can read it. Store the amount used for that attempt for the callback. Only the request holding the reservation may submit create. Save the returned payment ID on the attempt. A repeated request returns the same payment whatever its status. A concurrent request returns `in_flight` with the stored `orderRef` while create runs.
3. For a new attempt, rebuild the order or cart lines and total from the request. If Magento cannot edit the existing order, create a new order and return its new `orderRef`. The earlier attempt's payment must be terminal before replacing the order.
4. Use the existing payment-create path. Send metadata `agentCheckoutId` and `attempt`. For card, send the request's `sessionId`. For Bizum, send `bizumPhone` as `paymentMethod.bizum.phoneNumber`.
5. Right before create, compare the amount and currency in the create payload with `expectedTotal` and the requested currency. Return `total_changed` if either differs. In PrestaShop, make the check after `createMoneiPayment` recomputes the amount from the cart. Bizum create can send the push immediately.
6. Skip any new create after `submitBefore`. Return `unknown` with `orderRef` when the current attempt has no known payment or active create. Keep serving the stored payment on replay after the deadline.

WooCommerce calls `create_payment`. PrestaShop creates a guest customer, addresses and a cart. It calls `createMoneiPayment` and keeps the `cart_id` metadata and the `monei2_payment` row. Magento builds a guest quote and order and calls `CreatePayment::execute`.

### Payment callback rules

Use the existing verified payment callback to pay the agent order. Check the payment amount against the amount stored for its attempt. A cart can reprice before the callback if a promotion expires during 3DS.

On a verified late `FAILED` or `CANCELED` from an earlier attempt, keep the paid order's status and winning payment reference. WooCommerce must guard the signed IPN before it writes any status or payment metadata. Magento keeps its checks for invoiced orders and sibling payments. A matching `SUCCEEDED` for a canceled Magento order can restore and invoice that same order.

PrestaShop can recover an agent payment if the process died before it saved `monei2_payment`. Use the fetched-payment check and the verified `cart_id` and `agentCheckoutId` metadata to reach the cart. Apply the paid-order guard there too. Keep the normal order transition guard. Require the payment row for ordinary checkouts.

## Errors

Send the order answers below as JSON with HTTP 200. An order refusal returns the answer code in `error` and the fields in the table. `code` and `statusCode` in `create_failed` carry the original MONEI error values.

| Answer               | When the plugin uses it                                                                                                                                                   | Additional fields                                           | MONEI outcome                                                                                                                                      |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| `total_changed`      | The current amount or currency differs from what Complete accepted. Refuse before create.                                                                                 | Shop `message` when available.                              | `incomplete`. The agent updates the checkout.                                                                                                      |
| `out_of_stock`       | A requested item or quantity is unavailable. Refuse before create.                                                                                                        | Shop `message` when available.                              | `incomplete`. The agent updates the checkout.                                                                                                      |
| `mode`               | The requested mode does not match the shop's mode. Refuse before create.                                                                                                  | None.                                                       | `ready_for_complete` with a recoverable error.                                                                                                     |
| `in_flight`          | This attempt's create is still running.                                                                                                                                   | `orderRef`.                                                 | `complete_in_progress`. MONEI retries or looks up the payment.                                                                                     |
| `already_paid`       | Payments-service says the order `has already been paid` or `has already been authorized`. Map both duplicate errors here.                                                 | `orderRef`.                                                 | MONEI looks up the blocking payment from the earlier attempt. A paid payment follows the paid-order completion rule.                               |
| `pending_processing` | Payments-service says the order `is pending processing`. An earlier payment at `PENDING_PROVIDER` can block create. An unconfirmed `PENDING` payment alone allows create. | `orderRef`.                                                 | MONEI looks up the blocking payment from the earlier attempt. An open payment keeps `complete_in_progress`.                                        |
| `create_failed`      | Create failed and the outcome is final, for example an issuer decline.                                                                                                    | MONEI `code` and `statusCode`, plus `paymentId` when known. | `ready_for_complete` with `payment_declined` for an issuer decline or `payment_failed` for other failures, including an unregistered Bizum number. |
| `unknown`            | Create timed out, returned a 5xx or gave no response. Also use it after the submission deadline when no payment or active create is known.                                | `orderRef`.                                                 | `complete_in_progress` while MONEI recovers the outcome.                                                                                           |

If an earlier blocking payment fails, MONEI can replay the same attempt after the duplicate refusal. Use the same unique attempt record. If a create response was lost and the outcome is still unknown, return `unknown` with the stored `orderRef` for lookup and skip a new create. A returned payment with `statusCode: "E703"` is a pending payment. Return its payment ID.

A registration 400 for the prefix leaves the AgentShop untouched. A 409 for another account on the same host, prefix and mode needs staff recovery. A quote timeout or invalid quote is recoverable. An order transport timeout keeps the AgentCheckout in progress.

## Product feed

Serve a public GET at the feed suffix above, on the same storefront base path as the AgentShop. The URL requires no authentication. Include only published, visible, purchasable products and variants. Use a stable `item_id` that `agent.quote` accepts as its line `id`.

| Fields                                                    | OpenAI discovery schema                                                                                              |
| --------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `item_id`, `title`, `description`, `brand`, `seller_name` | Required strings. Use the item or variant's own ID, title and description.                                           |
| `url`, `image_url`                                        | Required public absolute URLs for the product detail page and its main image.                                        |
| `availability`                                            | Required. Use `in_stock`, `out_of_stock`, `pre_order`, `backorder` or `unknown` as appropriate for eligible items.   |
| `price`                                                   | Required. Use a major-unit amount and currency such as `18.00 USD`.                                                  |
| `target_countries`, `store_country`                       | Required market fields. Use a list of country codes and a single country code, respectively.                         |
| `group_id`, `listing_has_variations`, `variant_dict`      | Use on variant rows. Use the shared parent ID, `true` and the chosen option values. Give each row its own `item_id`. |

Use the discovery fields for v1. OpenAI checkout eligibility defaults to off. The merchant submits the feed URL in OpenAI Business Hub. [OpenAI product feed schema](https://developers.openai.com/commerce/specs/file-upload/products)

## Tests

Each plugin passes the applicable tests. Use PHPUnit for the contract cases and Playwright for the dev Connect flow. Run the cases marked **Real database** on the plugin's tunnel stack or in Task 18. Exercise the installed schema so the database itself enforces uniqueness.

1. Freeze the clock and verify the fixed signature vector. Task 11 also asserts the TypeScript output. Bug caught. The shop and MONEI sign different bytes or use different signature versions.
2. Refuse a wrong signature, stale `t`, a signed `agent.quote` on the order route and a wrong `agentShopId`. Bug caught. A request crosses the time, route or shop boundary.
3. Refuse a mode mismatch, a changed total or currency, and out-of-stock lines before create. Include a final recompute that changes the create amount. Bug caught. A payment starts in the wrong mode, at the wrong price or for unavailable stock.
4. Create a guest checkout on the MONEI gateway for the instrument. Check the card `sessionId`, Bizum phone and attempt metadata. Bug caught. A guest needs an account, the callback ignores the order, the card token fails its binding or the Bizum push lacks a phone.
5. Repeat the same attempt before and after `SUCCEEDED`. Get the same payment and reference each time and the paid order details once available. Bug caught. A retry replaces a payment or reports the wrong order.
6. **Real database.** Submit two concurrent `agent.order` calls for one attempt. Observe the same payment or `in_flight` with its `orderRef`. Assert one create. Bug caught. Two requests send two payments or Bizum pushes.
7. **Real database.** Try inserting the same `(agentCheckoutId, attempt)` twice. Assert that the database rejects the second row and retains the winning `orderRef`. Bug caught. The installed schema lets two requests reserve one attempt.
8. Start a new attempt after `FAILED` and get a new payment on the reused order or cart. Change the lines for another attempt and assert the new total. In Magento, exercise a new order when the old one cannot be edited. Bug caught. A new attempt reuses the failed payment or charges stale lines.
9. Map the paid and authorized duplicate errors to `already_paid` and the provider-pending duplicate to `pending_processing`. Keep `orderRef` in each. An earlier unconfirmed `PENDING` alone permits create. Bug caught. An authorized sale appears unpaid or an unconfirmed payment blocks a retry.
10. Return `unknown` with `orderRef` for a create timeout. Return `create_failed` with the MONEI error fields for a definitive decline. Bug caught. A possible push looks failed or a decline loses its reason.
11. Lose the first response and replay the attempt to recover `orderRef` without a second create. Replay an attempt with a payment after `submitBefore` and get that payment. A call after `submitBefore` without a known payment or create returns `unknown` and submits zero creates. Bug caught. Recovery loses the order reference or a replay sends another push.
12. Read an order before and after the callback pays it. Once the order exists, return `orderPaid` and its `orderUrl` where supported. Bug caught. A paid checkout never completes or an unpaid shop order appears paid.
13. Send a verified `SUCCEEDED` callback and assert that it pays the agent order. In WooCommerce, exercise both card and Bizum gateways. Then send signed `FAILED` and `CANCELED` callbacks from an earlier attempt. Assert the paid status and winning payment reference survive both. Bug caught. The plugin leaves an agent order unpaid or a late failure overwrites a successful sale.
14. PrestaShop. Call `createMoneiPayment` through an existing caller and assert the existing create payload. Bug caught. The new arguments change ordinary checkout.
15. PrestaShop. Use the fetched-payment check to recover an agent payment without a `monei2_payment` row. Refuse an ordinary payment with no row. On the recovered cart, send late signed `FAILED` and `CANCELED` after a sibling paid it. Bug caught. A crash strands a paid cart, accepts a payment without an agent link or lets a late callback overwrite a paid order.
16. PrestaShop. Expire a promotion during 3DS and reprice the cart higher. `SUCCEEDED` pays the agent order using the stored attempt amount. The same price change in ordinary checkout follows its existing failure rule. Bug caught. The buyer pays and the shop records a failed order, or ordinary checkout loses its amount check.
17. Magento. Deliver `FAILED` and then a matching `SUCCEEDED` on the same increment ID. Assert that the callback restores and pays the canceled order. Bug caught. A successful payment leaves the original order canceled.
18. Switch keys with Apple Pay off. Re-register once per switched mode and retry an initial failure on admin load and cron. Check the 401 and 403 prompt, deregistration on toggle off and Disconnect, and the hidden toggle on availability 404. Bug caught. MONEI keeps an old signing key, advertises a disconnected shop or asks for a reconnect while the feature is off.
19. Use the three pinned routes. Test plain permalinks in WooCommerce, friendly URLs off in PrestaShop, and direct signed POSTs with the store code and generated prefix in Magento. Bug caught. Shop URL settings break the signed routes or the feed.
20. Request the feed without authentication. Exclude hidden, draft, private and non-purchasable products. Quote each emitted `item_id`. Bug caught. The feed exposes unpublished products or advertises IDs the shop cannot quote.
21. **Tunnel stack.** Complete Connect with MONEI against the dev broker and verify the scoped key against the dev API. Turn on the toggle and check that the AgentShop registers on dev. Use `https://api.monei-dev.com/v1` for the SDK health check and registration. Use the Magento admin helper. Record the local WooCommerce and PrestaShop Playwright results since CI skips those specs. Bug caught. A dev integration key goes to the prod API or the toggle never registers a real AgentShop.

## Known limits

- MONEI waits when the payment succeeds before the shop order exists or when the shop still reports it as unpaid. A missing order 10 minutes after payment success alarms for callback investigation.
- A create accepted before `submitBefore` can still be running after the deadline. An unknown outcome can include a live Bizum push. MONEI needs a successful final payment lookup before closing an attempt with no payment at the 10-minute cutoff.
- OpenAI's standard upload currently targets the US. Additional markets depend on OpenAI's integration setup. [OpenAI geo tagging](https://developers.openai.com/commerce/specs/file-upload/products#geo-tagging)
