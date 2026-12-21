# MONEI agent shop contract (v1.2.1)

One contract for the WooCommerce, PrestaShop and Magento plugins. Each plugin plan copies this file without changes. A change gets a new version number and goes to all three plugins.

## Changelog

- v1.2.1 (2026-12-16). From the WooCommerce 7.6.1 review. No field changes. Three rule changes for every plugin: the skip of an earlier attempt with no payment, the refusal in a shop whose currency is not supported, and `PAID_OUT` as a success for `orderPaid`. Tests 20, 26 and 28 change.
  - An earlier attempt with no payment says nothing about the attempts before it: it sent no create, its create got `create_failed`, or it closed at the 600-second cutoff with no known payment. To decide on a new attempt, skip it as a `blocked` one is skipped.
  - A shop whose own currency is not one of the 7 supported currencies answers `total_changed` on an order, also in a supported currency. The currency check comes after the `order_cancelled` check and before the `unknown` of order rule 6.
  - `PAID_OUT` of the recorded payment counts as its success for `orderPaid`.
  - New example: a replay with `orderPaid: false`.
  - New known limit: a CDN can cache the feed. Test 20 runs against the origin.
- v1.2 (2026-12-16). One contract for all three plugins after the audit of WooCommerce 7.6.0 and the MONEI server.
  - `create_failed` carries `code` and `statusCode` as strings from the MONEI error body, and no `paymentId`. Every HTTP 4xx other than 408 is `create_failed`, after the duplicate messages of payments-service. A decline after create is a FAILED payment in the success shape.
  - New local `create_failed` codes: `order_cancelled` and `method_unavailable`.
  - Payment create uses `transactionType: SALE`, `allowedPaymentMethods` for the instrument, `autoRecover: false`, and the callback and complete URLs.
  - Defines a closed attempt and when a new attempt can start.
  - Defines the success of an earlier attempt: the lines check, the hold, the replay rule and the `orderPaid` rule.
  - `already_paid` is for a fresh submit only. Lists the local uses of `pending_processing`.
  - An absent optional field is omitted, never `null`. `lines` is nonempty. The shop checks the instrument only before create.
  - Signature: the registered key's `signingSecret`, `|now - t| <= 300`, and the 600-second auto-disable.
  - The `agentCheckoutId` format and column size.
  - The non-200 answers and how MONEI treats each one.
  - Quote: the checks MONEI applies, `unitAmount` is net, and `price_changed` is for the currency.
  - Registration: the preconditions, the availability cache, a manual key replacement and the retry rule.
  - Feed: the price, `sale_price` and seller field rules. The feed is a gzipped JSON Lines file at a fixed route that ends with `.jsonl.gz`.
  - New section "Example answers" with exact JSON.
  - Amounts are in minor units (major × 100). v1.2 supports EUR, USD, GBP, CHF, SEK, DKK and PLN. The shop refuses JPY and JOD.
  - Field types: every ID is a nonempty string, every amount a nonnegative integer.
  - The payment callback pays only when the payment matches the attempt's stored amount and the current order total. PrestaShop now holds a cart that repriced during 3DS (v1.1 paid it).
  - Magento always places a new order for a new attempt and cancels the old one (v1.1 did this only when the old order could not be edited).
  - Tests 6, 7 and 21 are required. Test 10 uses a real MONEI error body. Test 16 reverses its outcome. Tests 1, 2, 4, 7, 8, 9, 12, 18, 19, 20 and 21 change. Tests 22 to 28 are new.
  - New known limits.
- v1.1 (2026-12-04). Defines the quote totals arithmetic. No field changes.
- v1 (2026-11-30). First version.

## Scope

The plugin registers the AgentShop, answers signed quote and order calls, and serves a public product feed. The shop software owns product IDs, prices, tax, shipping and stock. MONEI hosts the UCP checkout and stores the AgentCheckout.

The plugin creates the payment. MONEI confirms card payments with the agent token. Creating a Bizum payment sends the push. The existing payment callback pays the shop order.

OpenAI uses the feed for discovery. Checkout runs in ChatGPT's browser on the shop's normal checkout.

## Registration

1. Call public `GET /v1/agent-shops/availability` without a key before showing "Sell through AI agents". Show the toggle only on HTTP 200. HTTP 404 hides the toggle and the reconnect prompt. Cache the answer for at most 1 hour. A timeout counts as off.
2. When the merchant turns the toggle on, call `PUT /v1/agent-shops/self` with the integration key for that mode. The key needs `agentShops:write`. Send `{installPrefix, enabled: true}`. Keep the returned `agentShopId` for request verification and the `profileUrl` for the merchant. The response also carries `enabled`.
3. After a key switch, re-register once per switched mode with its new integration key while agent sales are enabled. Re-register outside the Apple Pay guard. Retry a failed registration on admin page load, and on the shop software's cron where it has one, until it succeeds. PrestaShop retries on back-office load, at most once a minute. MONEI signs with the registered key until then.
4. When the merchant turns the toggle off or uses Disconnect, send `{installPrefix, enabled: false}` to the same route for each affected registration. On Disconnect, send it before clearing the integration key.
5. On HTTP 401 or 403 from the registration route, show "Reconnect with MONEI".
6. When the merchant replaces the key by hand instead of with Connect, send `{installPrefix, enabled: false}` with the old key and drop the local registration. The merchant must then use Connect again. While agent sales are on, show "Reconnect with MONEI".

MONEI registers only when all of these are true:

- the integration key's integration is `woocommerce`, `prestashop` or `magento`;
- the key's host is a plain HTTPS host name, with no IP address, no port and no userinfo;
- MONEI has agent checkout on. While it is off, `PUT /self` answers 404, as the availability route does;
- the `installPrefix` passes the rules below.

MONEI takes the host and integration from the integration key. It takes the mode from the key's account. The AgentShop identity is the host, install prefix and mode. A reconnect to the same account keeps the AgentShop ID and profile URL. A disabled AgentShop's profile returns 404. The live `profileUrl` can be on the account's custom domain.

On the dev stack, use the dev broker for Connect with MONEI. Send the SDK health check, registration, payment create and payment fetch to `https://api.monei-dev.com/v1`.

Use the storefront base path as `installPrefix`. Use the empty string for the root. For a subdirectory, start with `/`, remove the trailing slash and use only ASCII letters, digits, slash, underscore, period and hyphen. MONEI rejects `..`, double slashes and IP-literal hosts.

| Shop software | Key-switch hook                                                                     |
| ------------- | ----------------------------------------------------------------------------------- |
| WooCommerce   | `src/Settings/ConnectHandler.php::after_switch`, before the Apple Pay guard.        |
| PrestaShop    | `monei.php::afterConnectSwitch`, before the Apple Pay early return.                 |
| Magento       | `Service/Connect/ConnectService.php::afterSwitch`, outside the Apple Pay host loop. |

## Routes and signature rules

MONEI sends a JSON POST to `https://{key host}{installPrefix}{pinned suffix}`. The URL must stay on HTTPS and on the key's host. MONEI pins a resolved public IP for each call and follows zero redirects. The wall-clock limit is 5 seconds for a quote and 40 seconds for an order. Response bodies have a 256 KB cap. Get can replay an order to read the paid order with a 5-second timeout, at most once per 30 seconds per AgentCheckout.

| Shop software | Quote suffix                                              | Order suffix                                              |
| ------------- | --------------------------------------------------------- | --------------------------------------------------------- |
| WooCommerce   | `/?wc-api=monei_agent_quote`                              | `/?wc-api=monei_agent_order`                              |
| PrestaShop    | `/index.php?fc=module&module=monei&controller=agentquote` | `/index.php?fc=module&module=monei&controller=agentorder` |
| Magento       | `/monei/agent/quote/`                                     | `/monei/agent/order/`                                     |

The feed route is in [Product feed](#product-feed).

Use WooCommerce's `woocommerce_api_` actions so plain permalinks work. Use the pinned PrestaShop routes with friendly URLs off. Keep the pinned queries separate from the path when building the WooCommerce and PrestaShop URLs. Generate the Magento base URL for the store view. Include the store code and `index.php` in the registered prefix whenever the generated URL includes them. Verify direct signed POSTs with the store code enabled.

MONEI signs the raw body with `signatureHeader(body, {v2: [secret]})`. The secret is the `signingSecret` of the integration key that registered the AgentShop for that mode. Use the `MONEI-Signature` header. Pass the original body bytes, header and explicit secret to the PHP SDK's `MoneiClient::verifySignature`. Require a valid `v2` signature. Refuse missing or invalid signatures and missing secrets.

Check the signed `t` as a Unix timestamp in seconds. Refuse a missing or invalid `t`, or one where `|now - t| > 300`: a `t` too far in the future is refused too. The SDK checks the signature and the plugin checks the age. Require `type: "agent.quote"` on the quote route and `type: "agent.order"` on the order route. Require the registered `agentShopId` for the installation and mode. Verify these checks before doing quote or order work.

When MONEI cannot read the signing secret of the registered key (for example, the key was revoked), it does not call the shop. MONEI disables the AgentShop on the first shop call that comes 600 seconds or more after the first missing secret. A registration with `enabled: true` enables it again.

MONEI generates `agentCheckoutId` as `ucs_` + 32 lowercase hex characters (36 characters). Store it in a column that holds at least 64 ASCII characters. The test-only ID `ucs_contract_test` in the fixed signature vector is not in this format.

### Non-200 answers

On the quote and order routes, the shop answers these cases with these HTTP statuses. MONEI does not read the body of a non-200 answer. The feed has its own rules in [Product feed](#product-feed).

| Case                                                                                                   | HTTP status            |
| ------------------------------------------------------------------------------------------------------ | ---------------------- |
| The method is not POST.                                                                                | 405                    |
| A bad signature, `type`, `agentShopId` or `t`. A missing signing secret. A body over 256 KB.           | 401                    |
| A request field fails its rules.                                                                       | 400                    |
| A quote when the AgentShop is not registered or agent sales are off, or when the mode does not match.  | 404                    |
| An order when the AgentShop is not registered or agent sales are off, or when the mode does not match. | 200 `{"error":"mode"}` |
| A quote with a negative amount. This applies to PrestaShop and Magento; WooCommerce cannot make one.   | 422                    |
| A temporary failure.                                                                                   | 503                    |

How MONEI treats them:

- Any non-2xx answer is `shop_unavailable`. A 2xx body that fails the schema of the route is `invalid_shop_response`.
- For a quote, both give the agent platform HTTP 503.
- For an order, the attempt runs again on the agent's next Get. At checkout expiry with no `orderRef`, the checkout ends with `payment_failed`.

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

Both signed requests carry `type`, `mode` (`test` or `live`), `agentShopId` and `agentCheckoutId`. Only the order request carries the integer `attempt`. The shop calls use integer amounts in minor units: the major amount × 100. Every `currency` is one of the 9 MONEI currencies (common `Currency`: EUR, USD, GBP, JPY, CHF, SEK, DKK, PLN, JOD). v1.2 supports EUR, USD, GBP, CHF, SEK, DKK and PLN. The shop refuses JPY and JOD:

- A quote in JPY or JOD answers HTTP 200 with the usual body in the shop's currency, plus the `price_changed` message.
- An order in JPY or JOD answers `total_changed`. So does an order in any currency while the shop's own currency (the currency it quotes in) is not one of the 7 supported currencies, because the buyer accepted the quote before that change. Make this check after the replay of a stored attempt, the earlier-attempt checks and the `order_cancelled` check, and before the gateway check of [order rule 7](#order-rules), the `unknown` of [order rule 6](#order-rules), any new order, reservation or create. A replay of a stored attempt still answers its payment.

Types: every `id`, `lineId`, `selectedShipping`, `paymentId` and `orderRef` is a nonempty JSON string, also when the shop's own ID is an integer. Every amount is a nonnegative JSON integer. Every `quantity` is a positive JSON integer: leave out a line the shop cannot sell, never send it with quantity 0. MONEI refuses any other type as an invalid shop answer. A question mark marks an optional field. Omit an absent optional field, in requests and in answers. Never send `null`. `lines` is nonempty in every request.

### `agent.quote`

- Request `{lines: [{id, quantity}], currency, shippingAddress?, selectedShipping?}` in addition to the signed fields above. Use the shop's purchasable item ID for `id` and the shipping option ID for `selectedShipping`.
- Response `{lines: [{id, title, quantity, unitAmount, amountTax, amountTotal}], shippingOptions: [{id, title, amount}], totals: {subtotal, tax, shipping, total}, currency, messages: [{code, lineId?}]}`.
- Quote message codes are `out_of_stock`, `not_found`, `price_changed` and `no_shipping`. Use `lineId` when the message applies to one item. Use `price_changed` when the shop cannot quote in the requested currency, also for JPY and JOD.

Recalculate against current shop data on every quote. The amounts must add up to the totals by these rules (the same split as UCP totals). MONEI returns a recoverable error if they fail that check.

1. A line's `amountTotal` is its tax-inclusive total as the shop rounds it, and `amountTax` is its tax. `amountTax <= amountTotal`. The line net is `amountTotal - amountTax`. `unitAmount` is the net unit price, for display only: MONEI never checks `unitAmount × quantity`, because shops round the line net, not the unit.
2. Each `shippingOptions[].amount` is net of tax.
3. `totals.subtotal` = the sum of the line nets.
4. `totals.shipping` = the selected option's `amount`, or `0` when there is none.
5. `totals.tax` = the sum of the lines' `amountTax` plus the shipping tax. It is at least the sum of the lines' `amountTax`. When `totals.shipping` is `0`, it is exactly that sum.
6. `totals.total` = `subtotal + shipping + tax`. This is the amount the order step charges.

MONEI refuses a quote answer as `invalid_shop_response` when a rule above fails, when a `title` is empty, or when a message code is not one of the four. When the quoted lines leave out a requested item or change its quantity and the quote has no message, MONEI adds its own `item_unavailable` message for the agent.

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

Each order request carries exactly one instrument: `sessionId` for card or `bizumPhone` for Bizum.

Use the UCP v2026-08-25 postal address object for `shippingAddress` and `billingAddress`. Its fields are `street_address`, `extended_address`, `address_locality`, `address_region`, `address_country`, `postal_code`, `first_name`, `last_name` and `phone_number`. [Postal address schema](https://github.com/Universal-Commerce-Protocol/ucp/blob/v2026-08-25/source/schemas/common/types/postal_address.json)

The success response is `{paymentId, amount, currency, orderRef, orderUrl?, orderPaid?}`. Use the MONEI payment ID for `paymentId` and the value sent as the MONEI `orderId` for `orderRef`. The amount and currency describe the payment.

After payment success, the same call returns the same payment ID and reference. Once the shop order exists, return its paid status as the boolean `orderPaid` by the [replay rule](#replay-and-orderpaid), and its order page as `orderUrl` where the shop software has one. PrestaShop creates the order from the cart in the callback. Once that order exists, it returns the guest order-tracking page as `orderUrl` (`Link::getPageLink('guest-tracking', true, null, ['order_reference' => …, 'email' => …])`). Every shop software must return `orderUrl` with a paid order, because UCP `completed` requires `permalink_url`. MONEI waits for a paid shop order and its `orderUrl` before it sends UCP completion.

## Order rules

1. Use one guest order or cart per `agentCheckoutId` at a time. A new attempt reuses the order or cart and keeps `orderRef`, or it places a new order with a new `orderRef`. WooCommerce reuses the order: its callback sets an agent order to `failed` on CANCELED, so the order can take a new attempt. Magento always places a new order for a new attempt, and cancels the old one first. Use the MONEI gateway for the requested instrument. WooCommerce's callback can silently ignore an order on another gateway.
2. Reserve `(agentCheckoutId, attempt)` under a unique database key before create. Persist `orderRef` with that reservation so concurrent requests can read it. Store the amount, the currency and the [lines fingerprint](#earlier-attempt-success) used for that attempt for the callback. Only the request holding the reservation may submit create. Save the returned payment ID on the attempt. A repeated request returns the same payment whatever its status. A concurrent request returns `in_flight` with the stored `orderRef` while create runs.
3. Start a new attempt only when the earlier attempt that [Closed attempt](#closed-attempt) selects is closed. Rebuild the order or cart lines and total from the request.
4. Use the existing payment-create path with `transactionType: SALE`. Send metadata `agentCheckoutId` and `attempt`, `autoRecover: false`, the shop's payment callback URL as `callbackUrl` and the order's return page as `completeUrl`. For card, send `allowedPaymentMethods: ["card"]` and the request's `sessionId`. For Bizum, send `allowedPaymentMethods: ["bizum"]` and `bizumPhone` as `paymentMethod.bizum.phoneNumber`.
5. Right before create, compare the amount and currency in the create payload with `expectedTotal` and the requested currency. Return `total_changed` if either differs. JPY and JOD get `total_changed` earlier: see [Quote and order fields](#quote-and-order-fields). In PrestaShop, make the check after `createMoneiPayment` recomputes the amount from the cart. Bizum create can send the push immediately.
6. Skip any new create after `submitBefore`. Return `unknown` with `orderRef` when the current attempt has no known payment or active create. Record on the attempt that it sent no create. Keep serving the stored payment on replay after the deadline.
7. Check the instrument only before create. After the replay of a stored attempt and the earlier-attempt checks (a `pending_processing` or `already_paid` answer comes first), and before any new order or payment, check that the merchant has the gateway of the instrument on (card or Bizum). If it is off, answer `method_unavailable`. A replay answers its stored attempt, also while the gateway is off.

WooCommerce calls `create_payment`. PrestaShop creates a guest customer, addresses and a cart. It calls `createMoneiPayment` and keeps the `cart_id` metadata and the `monei2_payment` row. Magento builds a guest quote and order and calls `CreatePayment::execute`.

### Closed attempt

An attempt is closed when one of these is true:

- Its payment is FAILED, CANCELED, EXPIRED, REFUNDED or PARTIALLY_REFUNDED. A refund is a settlement by the merchant.
- Its payment is an unconfirmed card PENDING (`nextAction` CONFIRM).
- It sent no create, because `submitBefore` passed before the create call. It is closed at once.
- Its create got `create_failed` (a final HTTP 4xx refusal or a local code). It is closed at once.
- It has no known payment, and 600 seconds have passed since the shop reserved it. MONEI opens a new attempt only after its own final payment lookup, at `attemptStartedAt` + 600 seconds, found no payment. The cutoff assumes a shop clock close to MONEI's.

An attempt is `blocked` when payments-service refused its create with a duplicate error (`already_paid` or `pending_processing`). A `blocked` attempt is never closed by time. An attempt has no payment when it sent no create, when its create got `create_failed`, or when it closed at the 600-second cutoff with no known payment. Such an attempt says nothing about the attempts before it: a payment of an earlier attempt can still be open. To decide on a new attempt, skip each earlier attempt that is `blocked` or has no payment, and check the latest earlier attempt that is neither. When no such attempt is left and at least one skipped attempt is `blocked`, answer `pending_processing`: MONEI saw a payment for this `orderRef` that the shop has no record of. The current attempt's own `blocked` record is not an earlier attempt: its resubmit retries the create.

### Earlier attempt success

The lines fingerprint of an attempt is a hash of its purchasable item IDs and quantities, sorted, and of the selected shipping option's method and label. Two shipping options at one price must give different fingerprints.

When the verified callback reports SUCCEEDED for an earlier attempt (not the current one):

- Run the usual callback checks: the cancelled order, the review hold, and the amount and currency.
- Pay the order only when that attempt's stored amount, currency and lines fingerprint equal the current order. Compute the current fingerprint from the live order, so a merchant edit of the items is caught. A missing stored fingerprint is a mismatch. Never compare empty with empty.
- Otherwise hold the order and add a note. The replay of that attempt then answers its payment with `orderPaid: false`, and MONEI alarms `unpaid_order`.
- The lines check ignores the address. An earlier payment can pay an order that ships to the later attempt's address.

An earlier AUTHORIZED payment holds the order. SALE never authorizes.

### Replay and `orderPaid`

A replay of a stored attempt always answers its own payment in the success shape. `orderPaid` is:

- `false` when the order is not paid;
- `false` when the order is paid and records another payment as its succeeded payment;
- `true` when the order is paid and records this payment, or records no succeeded payment (for example, the merchant paid it by hand).

A recorded payment that went from SUCCEEDED to PAID_OUT is still the succeeded payment.

On `orderPaid: false`, MONEI alarms `unpaid_order` for staff. MONEI has no path for `already_paid` on a replay.

`already_paid` is only for a fresh submit: the current attempt has no stored payment, and the payment of another attempt succeeded. The order can still be unpaid (held, cancelled, or its callback not yet in). MONEI finds that payment by `orderRef` and replays its attempt.

| Shop software | Succeeded-payment record                                                                                                                                       | Lines fingerprint                                                                                                                                                       |
| ------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| WooCommerce   | `_payment_order_number_monei` with `_payment_order_status_monei` = `SUCCEEDED` or `PAID_OUT`. MONEI sends no refund callback, so a refund leaves it as it was. | Order meta `_monei_agent_lines_<attempt>`, written when the order is rebuilt for the attempt. The shipping part is `method_id:instance_id` and the rate's `get_name()`. |

### Payment callback rules

Use the existing verified payment callback to pay the agent order. Pay only when the payment's amount and currency equal the attempt's stored amount and currency and the current order or cart total and currency. Otherwise hold the order and add a note. A cart can reprice before the callback if a promotion expires during 3DS. Then the amounts differ and the order is not paid: see [Known limits](#known-limits). Pay an agent order only from the verified callback, never from the buyer's return to `completeUrl`.

On a verified late `FAILED` or `CANCELED` from an earlier attempt, keep the paid order's status and winning payment reference. WooCommerce must guard the signed IPN before it writes any status or payment metadata. Magento keeps its checks for invoiced orders and sibling payments. A matching `SUCCEEDED` for a canceled Magento order can restore and invoice that same order.

PrestaShop can recover an agent payment if the process died before it saved `monei2_payment`. Use the fetched-payment check and the verified `cart_id` and `agentCheckoutId` metadata to reach the cart. Apply the paid-order guard there too. Keep the normal order transition guard. Require the payment row for ordinary checkouts.

## Errors

Send the order answers below as JSON with HTTP 200. An order refusal returns the answer code in `error` and the fields in the table. [Example answers](#example-answers) gives the exact JSON of each one.

| Answer               | When the plugin uses it                                                                                                                                                                                                                                                                                                                                                                                | Additional fields                                    | MONEI outcome                                                                                                            |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| `total_changed`      | The current amount or currency differs from what Complete accepted. Refuse before create.                                                                                                                                                                                                                                                                                                              | Shop `message` when available.                       | `incomplete`. The agent updates the checkout.                                                                            |
| `out_of_stock`       | A requested item or quantity is unavailable. Refuse before create.                                                                                                                                                                                                                                                                                                                                     | Shop `message` when available.                       | `incomplete`. The agent updates the checkout.                                                                            |
| `mode`               | The requested mode does not match the shop's mode, or agent sales are off. Refuse before create.                                                                                                                                                                                                                                                                                                       | None.                                                | `ready_for_complete` with a recoverable error.                                                                           |
| `in_flight`          | This attempt's create is still running.                                                                                                                                                                                                                                                                                                                                                                | `orderRef`.                                          | `complete_in_progress`. MONEI retries or looks up the payment.                                                           |
| `already_paid`       | Payments-service says the order `has already been paid` or `has already been authorized`. Also on a fresh submit when the payment of another attempt succeeded, also when the order is cancelled.                                                                                                                                                                                                      | `orderRef`.                                          | MONEI looks up the payment by `orderRef` and replays its attempt. A paid payment follows the paid-order completion rule. |
| `pending_processing` | Payments-service says the order `is pending processing`. Also: the order is held, a later attempt exists and the order is not paid, the earlier attempt that [Closed attempt](#closed-attempt) selects is not closed, or no earlier attempt is left after the skip of [Closed attempt](#closed-attempt) and a skipped attempt is `blocked`. An unconfirmed card `PENDING` payment alone allows create. | `orderRef`.                                          | The same as `already_paid`. An open payment keeps `complete_in_progress`.                                                |
| `create_failed`      | Create got a final refusal: an HTTP 4xx other than 408 that is not a duplicate message, whatever else the body holds. This includes 429, because a throttled request creates no payment, and a 403 with an HTML body. Also the local codes below.                                                                                                                                                      | `code` and `statusCode`, as strings. No `paymentId`. | `ready_for_complete` with `payment_failed`.                                                                              |
| `unknown`            | Create got no response, timed out, or returned 408, a 5xx, or a 2xx or 3xx with no payment ID. Also use it after the submission deadline when no payment or active create is known.                                                                                                                                                                                                                    | `orderRef`.                                          | `complete_in_progress` while MONEI recovers the outcome.                                                                 |

Map a create error in this order:

1. No response, a 2xx or 3xx with no payment ID, 408 or a 5xx gives `unknown`.
2. The duplicate messages of payments-service give `already_paid` or `pending_processing`.
3. Every other 4xx gives `create_failed`. `code` is the MONEI error body's `status` when it is a nonempty string, else the HTTP status as a string. `statusCode` is the HTTP status as a string.

The MONEI error body is `{status, statusCode, message, requestId, requestTime, details}`. It has no `code` and no `paymentId`.

A decline after create is a FAILED payment, not a create error. Answer it in the success shape with its `paymentId`.

The local `create_failed` codes have `code` = `statusCode` = the code:

| Code                 | When the plugin uses it                                                                                                                                                                                                                                |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `order_cancelled`    | The merchant cancelled the order, and no earlier payment succeeded or is still open. Check the earlier attempt that [Closed attempt](#closed-attempt) selects. An open earlier payment gives `pending_processing`, and a succeeded one `already_paid`. |
| `method_unavailable` | The merchant turned off the gateway of the request's instrument (card or Bizum). See order rule 7.                                                                                                                                                     |

The agent platform gets `payment_failed` for both codes. Each new attempt gets the same refusal until the checkout expires.

If an earlier blocking payment fails, MONEI can replay the same attempt after the duplicate refusal. Use the same unique attempt record. If a create response was lost and the outcome is still unknown, return `unknown` with the stored `orderRef` for lookup and skip a new create. A returned payment with `statusCode: "E703"` is a pending payment. Return its payment ID.

A registration 400 for the prefix leaves the AgentShop untouched. A 409 for another account on the same host, prefix and mode needs staff recovery. A quote timeout or invalid quote is recoverable. An order transport timeout keeps the AgentCheckout in progress.

## Example answers

Each answer is the exact one-line JSON. A plugin test can swap the IDs (`orderRef`, `paymentId`), the `orderUrl` and the shop text in `message` for its own. `total_changed` and `out_of_stock` may add the shop's `message` last. Every other field compares exactly, in this key order.

A success:

```text
{"paymentId":"af6029f80f5fc73a8ad2753eea0b1be0","amount":3025,"currency":"EUR","orderRef":"1234"}
```

A success after the callback paid the order:

```text
{"paymentId":"af6029f80f5fc73a8ad2753eea0b1be0","amount":3025,"currency":"EUR","orderRef":"1234","orderPaid":true,"orderUrl":"https://shop.example.com/checkout/order-received/1234/?key=wc_order_abc123"}
```

A replay of an attempt whose payment the order does not record as its succeeded payment:

```text
{"paymentId":"af6029f80f5fc73a8ad2753eea0b1be0","amount":3025,"currency":"EUR","orderRef":"1234","orderPaid":false,"orderUrl":"https://shop.example.com/checkout/order-received/1234/?key=wc_order_abc123"}
```

`total_changed`:

```text
{"error":"total_changed"}
```

`out_of_stock`:

```text
{"error":"out_of_stock","message":"A requested item or quantity is unavailable."}
```

`mode`:

```text
{"error":"mode"}
```

`in_flight`:

```text
{"error":"in_flight","orderRef":"1234"}
```

`already_paid`:

```text
{"error":"already_paid","orderRef":"1234"}
```

`pending_processing`:

```text
{"error":"pending_processing","orderRef":"1234"}
```

`unknown`:

```text
{"error":"unknown","orderRef":"1234"}
```

A real MONEI 400 body, from a create with an invalid `currency` on the dev API:

```text
{"status":"BadRequestError","statusCode":400,"message":"Invalid option: expected one of \"EUR\"|\"USD\"|\"GBP\"|\"JPY\"|\"CHF\"|\"SEK\"|\"DKK\"|\"PLN\"|\"JOD\" at \"body.currency\"","requestId":"03cc62dd-afdc-492b-a390-3dd0fe6d9ef5","requestTime":"2026-12-16T15:57:51Z","details":{"errors":[],"properties":{"body":{"errors":[],"properties":{"currency":{"errors":["Invalid option: expected one of \"EUR\"|\"USD\"|\"GBP\"|\"JPY\"|\"CHF\"|\"SEK\"|\"DKK\"|\"PLN\"|\"JOD\""]}}}}}}
```

`create_failed` for that body:

```text
{"error":"create_failed","code":"BadRequestError","statusCode":"400"}
```

`order_cancelled`:

```text
{"error":"create_failed","code":"order_cancelled","statusCode":"order_cancelled"}
```

`method_unavailable`:

```text
{"error":"create_failed","code":"method_unavailable","statusCode":"method_unavailable"}
```

A quote for the request lines `[{"id":"42","quantity":2}]` with `selectedShipping` `flat_rate:1`:

```text
{"lines":[{"id":"42","title":"Organic cotton T-shirt","quantity":2,"unitAmount":1000,"amountTax":420,"amountTotal":2420}],"shippingOptions":[{"id":"flat_rate:1","title":"Flat rate","amount":500},{"id":"local_pickup:2","title":"Local pickup","amount":0}],"totals":{"subtotal":2000,"tax":525,"shipping":500,"total":3025},"currency":"EUR","messages":[]}
```

## Product feed

Serve a public GET and HEAD on the AgentShop's storefront. The URL requires no authentication. Include only published, visible, purchasable products and variants. Use a stable `item_id` that `agent.quote` accepts as its line `id`.

The body is a gzip-compressed JSON Lines file: one OpenAI product object per line, UTF-8, each line ended by `\n`. Answer `200` with `Content-Type: application/gzip` and the gzip bytes. Send no `Content-Encoding` header: the file itself is the gzip, so a client must not decompress it in transit. The URL path ends with `.jsonl.gz` and has no query string.

Each shop software serves these URLs. They all give the same body. A URL ends with `.jsonl.gz` also on the fallback, so Business Hub accepts it.

| Shop software | Feed URLs                                                                                                                                                                                                                                                                                                                                                                                           |
| ------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| WooCommerce   | `{home path}/monei-agent-feed.jsonl.gz` and the fallback `{home path}/index.php/monei-agent-feed.jsonl.gz`, where `{home path}` is the path of `home_url()`. Match the request path, less the home path, in `parse_request` or earlier, so no rewrite rule or flush is needed. `/?wc-api=monei_agent_feed` is a deprecated alias with the same body.                                                |
| PrestaShop    | `{base URI}monei-agent-feed.jsonl.gz` and the fallback `{base URI}index.php/monei-agent-feed.jsonl.gz`, where `{base URI}` is `Shop::getBaseURI()`, with no language prefix. Match the request path, less the base URI, in an `actionDispatcherBefore` hook on front requests: the Dispatcher routes neither path by itself when friendly URLs are off. Register the hook in an upgrade script too. |
| Magento       | `{store view base URL}monei-agent-feed.jsonl.gz` only, from a custom router. That base URL already holds `index.php/` and the store code when the store's generated URLs do, so it needs no separate fallback.                                                                                                                                                                                      |

The plugin shows one feed URL, so the merchant can submit it in OpenAI Business Hub: WooCommerce shows the first URL with pretty permalinks and the fallback with plain permalinks; PrestaShop shows the first URL with friendly URLs on and the fallback with them off; Magento shows its one URL.

Send the file so that no server compresses it again or caches it longer than these rules permit:

- Before any output, turn off `zlib.output_compression`, end every output buffer, send `Content-Length` with the gzip byte count, write the bytes and exit. WooCommerce also defines `DONOTCACHEPAGE`.
- On a `200`, send `Cache-Control: public, max-age=60`. On a `404`, `405` or `503`, send `Cache-Control: no-store`.
- Answer HEAD with the same status and headers as GET and no body.

| Fields                                                    | OpenAI discovery schema                                                                                              |
| --------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `item_id`, `title`, `description`, `brand`, `seller_name` | Required strings. Use the item or variant's own ID, title and description.                                           |
| `url`, `image_url`                                        | Required public absolute URLs for the product detail page and its main image.                                        |
| `availability`                                            | Required. Use `in_stock`, `out_of_stock`, `pre_order`, `backorder` or `unknown` as appropriate for eligible items.   |
| `price`, `sale_price`                                     | `price` is required. Use a major-unit amount and currency such as `18.00 USD`. See the price rules below.            |
| `seller_url`, `seller_privacy_policy`, `seller_tos`       | See the seller rules below.                                                                                          |
| `target_countries`, `store_country`                       | Required market fields. Use a list of country codes and a single country code, respectively.                         |
| `group_id`, `listing_has_variations`, `variant_dict`      | Use on variant rows. Use the shared parent ID, `true` and the chosen option values. Give each row its own `item_id`. |

Price rules:

1. The active price is the price the storefront shows and charges. The regular price is the regular price on the same tax basis.
2. Compare the two in minor units. When regular > active > 0, send `price` = regular and `sale_price` = active. Otherwise send `price` = active and no `sale_price`.
3. When the active price is 0 or less, skip the row.

Seller rules:

- `seller_url` is the shop's home URL.
- Send `seller_privacy_policy` only when the privacy page is published.
- Send `seller_tos` only when the terms page exists, is published and has a permalink. Never fall back to the home URL.

Other rules:

- Send no `is_eligible_checkout`. The merchant submits the feed URL in OpenAI Business Hub.
- Cache the feed for 60 seconds. While another request rebuilds it, serve a stale copy of up to 5 minutes.
- Answer 404 when the AgentShop is not registered or agent sales are off. Answer 503 with `Retry-After` when a rebuild runs and no stale copy exists. Answer 405 with `Allow: GET, HEAD` to any other method.
- Skip a row with no image or URL, and every row the quote would refuse.

| Shop software | Active price                      |
| ------------- | --------------------------------- |
| WooCommerce   | `wc_get_price_to_display($item)`. |

[OpenAI product feed schema](https://developers.openai.com/commerce/specs/file-upload/products)

## Tests

Each plugin passes the applicable tests. Tests 6, 7 and 21 are required for every plugin. Use PHPUnit for the contract cases. Run the cases marked **Real database** on a real database of the shop software, so the installed schema itself enforces uniqueness.

1. Freeze the clock and verify the fixed signature vector. Also assert the TypeScript output. Bug caught. The shop and MONEI sign different bytes or use different signature versions.
2. Refuse a wrong signature, a stale `t`, a `t` more than 300 seconds in the future, a signed `agent.quote` on the order route and a wrong `agentShopId`. Bug caught. A request crosses the time, route or shop boundary.
3. Refuse a mode mismatch, a changed total or currency, and out-of-stock lines before create. Include a final recompute that changes the create amount. Bug caught. A payment starts in the wrong mode, at the wrong price or for unavailable stock.
4. Create a guest checkout on the MONEI gateway for the instrument. Check `transactionType: SALE`, the card `sessionId`, the Bizum phone and the attempt metadata. Bug caught. A guest needs an account, the callback ignores the order, the payment only authorizes, the card token fails its binding or the Bizum push lacks a phone.
5. Repeat the same attempt before and after `SUCCEEDED`. Get the same payment and reference each time and the paid order details once available. Bug caught. A retry replaces a payment or reports the wrong order.
6. **Real database.** Submit two concurrent `agent.order` calls for one attempt. Observe the same payment or `in_flight` with its `orderRef`. Assert one create. MONEI's e2e concurrency case can run this test against the shop. A skipped run counts as not run. Bug caught. Two requests send two payments or Bizum pushes.
7. **Real database.** Through the plugin's own install and reserve code, try to reserve the same `(agentCheckoutId, attempt)` twice. Assert that the database rejects the second row and retains the winning `orderRef`. Bug caught. The installed schema lets two requests reserve one attempt.
8. Start a new attempt after `FAILED` and get a new payment on the reused order or cart. Change the lines for another attempt and assert the new total. In Magento, assert a new order with a new `orderRef`, and the old order cancelled. Bug caught. A new attempt reuses the failed payment or charges stale lines.
9. Map the paid and authorized duplicate errors to `already_paid` and the provider-pending duplicate to `pending_processing`. Keep `orderRef` in each. An earlier unconfirmed `PENDING` alone permits create. An earlier open payment answers `pending_processing`. Bug caught. An authorized sale appears unpaid, an unconfirmed payment blocks a retry, or a second payment starts while the first can still charge the buyer.
10. Return `unknown` with `orderRef` for a create timeout, a 408 and a 5xx. For a MONEI 400, use the real body of [Example answers](#example-answers) and return its `create_failed` example exactly. Return `create_failed` for a 429 and for a 4xx with a body that is not JSON. Bug caught. A possible push looks failed, a create that never ran stalls the checkout, or the answer fails MONEI's schema and the checkout retries until it expires.
11. Lose the first response and replay the attempt to recover `orderRef` without a second create. Replay an attempt with a payment after `submitBefore` and get that payment. A call after `submitBefore` without a known payment or create returns `unknown` and submits zero creates. Bug caught. Recovery loses the order reference or a replay sends another push.
12. Read an order before and after the callback pays it. Once the order exists, return `orderPaid` by the replay rule and its `orderUrl` where supported. Bug caught. A paid checkout never completes or an unpaid shop order appears paid.
13. Send a verified `SUCCEEDED` callback and assert that it pays the agent order. In WooCommerce, exercise both card and Bizum gateways. Then send signed `FAILED` and `CANCELED` callbacks from an earlier attempt. Assert the paid status and winning payment reference survive both. Bug caught. The plugin leaves an agent order unpaid or a late failure overwrites a successful sale.
14. PrestaShop. Call `createMoneiPayment` through an existing caller and assert the existing create payload. Bug caught. The new arguments change ordinary checkout.
15. PrestaShop. Use the fetched-payment check to recover an agent payment without a `monei2_payment` row. Refuse an ordinary payment with no row. On the recovered cart, send late signed `FAILED` and `CANCELED` after a sibling paid it. Bug caught. A crash strands a paid cart, accepts a payment without an agent link or lets a late callback overwrite a paid order.
16. PrestaShop. Expire a promotion during 3DS and reprice the cart higher. After `SUCCEEDED`, the order is not paid, and the order call answers the payment with `orderPaid: false`. The same price change in ordinary checkout follows its existing failure rule. Bug caught. A repriced order appears paid, or ordinary checkout loses its amount check.
17. Magento. Deliver `FAILED` and then a matching `SUCCEEDED` on the same increment ID. Assert that the callback restores and pays the canceled order. Bug caught. A successful payment leaves the original order canceled.
18. Switch keys with Apple Pay off. Re-register once per switched mode and retry an initial failure on admin load and cron. Check the 401 and 403 prompt, deregistration on toggle off, Disconnect and a manual key replacement, and the hidden toggle on availability 404. Bug caught. MONEI keeps an old signing key, advertises a disconnected shop or asks for a reconnect while the feature is off.
19. Use the two pinned routes. Test plain permalinks in WooCommerce, friendly URLs off in PrestaShop, and direct signed POSTs with the store code and generated prefix in Magento. Bug caught. Shop URL settings break the signed routes.
20. Run this test against the origin, not through a CDN. Without authentication, request the URL the plugin shows, every other feed URL of its shop software that the test shop routes, and for WooCommerce the alias `/?wc-api=monei_agent_feed`. Each answers `200`, `Content-Type: application/gzip`, `Cache-Control: public, max-age=60` and no `Content-Encoding`. Each body gunzips to the same JSON Lines, one product object per line. A HEAD answers the same headers with no body. With agent sales off, the URL answers `404` with `Cache-Control: no-store`. Exclude hidden, draft, private and non-purchasable products. Quote each emitted `item_id`. Check `sale_price` on a product on sale. Bug caught. The feed exposes unpublished products, advertises IDs the shop cannot quote, shows a wrong price, stays live in a cache after agent sales are off, or is a file that OpenAI Business Hub refuses (plain NDJSON, a URL that does not end with `.jsonl.gz`, or a body compressed again in transit).
21. **Tunnel stack.** Complete Connect with MONEI against the dev broker and verify the scoped key against the dev API. Turn agent sales off and check that the profile answers 404. Turn them on and check that the AgentShop registers on dev and the profile answers 200. Use `https://api.monei-dev.com/v1` for the SDK health check and registration. Connect needs a human sign-in, so record the run. Bug caught. A dev integration key goes to the prod API or the toggle never registers a real AgentShop.
22. Cancel the order with no earlier payment open or succeeded, and get the `order_cancelled` example. With an earlier payment still open, get `pending_processing`. With an earlier payment that succeeded, get `already_paid`. Bug caught. A final refusal while the old payment can still charge the buyer, or a `payment_failed` while the buyer's money is taken.
23. Turn off the gateway of each instrument and get the `method_unavailable` example, with no new order and no reservation. Turn off only the Bizum gateway and complete a card sale. Replay a stored paid attempt while its gateway is off and get its payment. Bug caught. A swapped gateway check refuses every sale, or a paid checkout never completes.
24. Make an earlier attempt succeed with the same amount, currency and lines as the current order: the order is paid, and the replay of that attempt answers `orderPaid: true`. Repeat with a different amount, currency or lines, and with no stored fingerprint: the order is held, and the replay answers `orderPaid: false`. Bug caught. The buyer is charged and the checkout never completes, or the shop ships goods the buyer did not pay for.
25. Let attempt 2 have its own payment, then let attempt 1's payment pay the order. The replay of attempt 2 answers its payment with `orderPaid: false`. Pay an order by hand after a FAILED attempt: the replay answers `orderPaid: true`. Bug caught. MONEI reports a second, unpaid payment as completed, or false `unpaid_order` alarms stop a checkout.
26. Leave an earlier attempt with no known payment. At 599 seconds after its reservation, the next attempt gets `pending_processing`. At 600 seconds, it creates. An attempt with no payment does not decide. Leave a card PENDING payment with `nextAction` CONFIRM on attempt 1. Let attempt 2 send no create. Move the payment to a challenge. Attempt 3 gets `pending_processing`. Repeat this case with attempt 2 closed by `create_failed`, and with attempt 2 closed at 600 seconds with no known payment. Then let attempt 1 send no create and attempt 2 get a duplicate refusal: attempt 3 gets `pending_processing`. When every earlier attempt has no payment, the new attempt creates. A `blocked` attempt is never closed by time. Bug caught. One lost create blocks every later attempt until expiry, or a second payment starts while an earlier one can still charge the buyer.
27. Assert each order answer the plugin makes, and the quote example, against its literal in [Example answers](#example-answers). Assert that every ID is a JSON string. Bug caught. The plugin sends an answer that MONEI's schema refuses (for example an integer ID), and the checkout retries until it expires or the agent gets 503.
28. Set the shop currency to JPY, then quote and order in JPY. Repeat with JOD. Each quote has the `price_changed` message. Each order answers the `total_changed` example, with no new order, no reservation and no create. Also order in EUR while the shop currency is JPY, after `submitBefore`: `total_changed`, with no new order and no reservation. Seed a stored JPY attempt with its payment in the database (WooCommerce: or one that 7.6.0 made), replay it and get its payment. Bug caught. A JPY or JOD agent payment charges an amount the buyer did not accept or fails MONEI's amount check, or a check for 0 decimals only lets JOD through, or a shop that changed to JPY saves an order on the deadline path.

## Known limits

- MONEI waits when the payment succeeds before the shop order exists or when the shop still reports it as unpaid. A missing order 10 minutes after payment success alarms for callback investigation.
- A create accepted before `submitBefore` can still be running after the deadline. An unknown outcome can include a live Bizum push. MONEI needs a successful final payment lookup before closing an attempt with no payment at the 10-minute cutoff.
- A PrestaShop cart that changes price before the callback gives an unpaid order with `orderPaid: false`.
- PrestaShop holds no stock between create and callback. Stock can sell out during 3DS or a Bizum push, and the paid order oversells.
- A quote with a negative amount gets HTTP 422, so the agent platform gets 503.
- `order_cancelled` and `method_unavailable` keep the agent platform retrying until the checkout expires.
- MONEI also accepts `create_failed` with an integer or null `code` and `statusCode`, the WooCommerce 7.6.0 shape. A plugin must still send strings.
- MONEI alarms `unpaid_order` on every replay with `orderPaid: false`, also when the replay comes before the shop has the callback. Staff check the order before they act.
- Late earlier payment: a payment made after the closed-attempt cutoff, because of a slow shop clock or a create with no HTTP timeout. Its callback goes through the lines check, and a second success on a paid order adds a refund note. On a cancelled order, if a later attempt closed in between, the next attempt can get `order_cancelled` while that payment holds the buyer's money. The callback adds a refund note.
- The lines fingerprint cannot tell apart two rates of one shipping method instance with the same cost and the same label.
- When every earlier attempt is `blocked` or has no payment, at least one is `blocked`, and the blocking payment then fails, the shop still answers `pending_processing`, so the checkout waits until it expires.
- v1.2 does not support JPY or JOD, because the MONEI API docs and the plugins do not agree on the unit of their payment amounts. The shop refuses them, so no new payment starts in them. A shop whose currency is not a MONEI currency (for example NOK) quotes in a currency MONEI refuses, so the agent gets 503. Its order answers `total_changed`. MONEI cannot take its payments anyway. A v1.2.x adds them after MONEI settles the amount unit.
- The feed format and route are not yet proven against OpenAI Business Hub. Business Hub refused plain NDJSON, and OpenAI support was asked on 2026-12-16. A v1.2.x may change the route, and then keeps the v1.2 URLs as aliases with the same body.
- A web server or CDN rule that sends every `.gz` URI to static file handling (for example an nginx `location ~* \.gz$` block) answers 404 for every feed URL before PHP runs. The merchant must change that rule.
- A CDN in front of the shop can cache the feed. Cloudflare caches every `.gz` URL by default. When agent sales are off, an edge that follows the origin `max-age` serves the cached `200` for up to 60 seconds (11 to 16 seconds were seen). An edge cache rule can keep it longer. Cloudflare also sends clients its Browser Cache TTL, by default `max-age=14400`, so a client can keep the feed for up to 4 hours. The merchant can bypass the cache for the feed URL.
- OpenAI's standard upload currently targets the US. Additional markets depend on OpenAI's integration setup. [OpenAI geo tagging](https://developers.openai.com/commerce/specs/file-upload/products#geo-tagging)
