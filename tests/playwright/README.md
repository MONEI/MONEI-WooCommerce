# E2E suite

Playwright specs that pay with real MONEI test cards on a real WordPress site.

Every run leaves real test mode orders behind on the MONEI account.

## Running

The suite brings its own WordPress through [`wp-env`](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/), so the only thing it needs from you is a MONEI test key.

```bash
cp tests/playwright/.env.example tests/playwright/.env   # then set MONEI_TEST_API_KEY
pnpm test:e2e:start   # boots wp-env, then seeds the store
pnpm test:e2e
pnpm test:e2e:stop
```

`pnpm test:e2e:seed` re-seeds without restarting. Environment variables set in the shell win over the `.env` file.

`agent-feed.spec.js` needs no MONEI key and no seed. It turns on taxes for its own run, then restores every option it changed. On wp-env it activates WooCommerce and the plugin, and leaves them active.

### Against an existing site instead

Point the suite at a store you already run — a tunnelled local site, or staging — by naming **both** halves:

| Variable             | Meaning                                                     |
| -------------------- | ----------------------------------------------------------- |
| `MONEI_E2E_WP_DIR`   | docker-compose directory of the site, used by WP-CLI.       |
| `MONEI_E2E_BASE_URL` | Public URL of that **same** site, which the browser drives. |

```bash
MONEI_E2E_WP_DIR=/path/to/woocommerce \
MONEI_E2E_BASE_URL=https://your-tunnel.ngrok-free.dev \
pnpm test:e2e
```

Setting `MONEI_E2E_WP_DIR` is what switches away from wp-env. Both are then required: the suite pays through the browser and reconfigures the site through WP-CLI, so a default on either one could take real payments on one site while changing settings on another.

Under wp-env the two cannot diverge, because WP-CLI runs inside the instance the URL points at. The URL is derived rather than configured (`http://localhost:8888`, or `WP_ENV_PORT`), and a `MONEI_E2E_BASE_URL` naming any other site is refused rather than honoured.

## Settings

| Variable                      | Required                | Meaning                                                                             |
| ----------------------------- | ----------------------- | ----------------------------------------------------------------------------------- |
| `MONEI_TEST_API_KEY`          | yes                     | Test mode key of the account the suite pays with. Seeding fails on a live mode key. |
| `MONEI_TEST_ACCOUNT_ID`       | no                      | Cross-checked against the account the key belongs to; a mismatch stops the run.     |
| `MONEI_E2E_WP_DIR`            | no                      | Switches from wp-env to an existing docker-compose site.                            |
| `MONEI_E2E_BASE_URL`          | with `MONEI_E2E_WP_DIR` | Public URL of that site.                                                            |
| `MONEI_E2E_WP_ADMIN_USER`     | with `MONEI_E2E_WP_DIR` | wp-admin user for the Connect specs. Under wp-env: `admin`.                         |
| `MONEI_E2E_WP_ADMIN_PASSWORD` | with `MONEI_E2E_WP_DIR` | Its password. Under wp-env: `password`.                                             |

The account id is derived from the key, so `MONEI_TEST_ACCOUNT_ID` only exists to catch a key and an id that disagree.

## What the seed does

`tests/playwright/seed.js` builds the store every spec assumes, rather than leaving it to whoever set the site up. It is idempotent.

-   **Store settings** — EUR, a Spanish store address, taxes off, coupons and guest checkout on. Currency and country are load bearing: the specs pay in EUR from a Madrid address, and the express specs assert on fixed amounts.
-   **No shipping methods** — with none, `WC()->cart->needs_shipping()` is false, so checkout asks for no shipping address and express skips its shipping callbacks. Adding one changes every total.
-   **A product and a shortcode checkout page** — WooCommerce's own checkout page carries the Checkout block on a modern install, so the classic form needs a page of its own.
-   **Moves the order id sequence past `Date.now()`** — MONEI keeps `orderId` unique per account and the plugin sends the WooCommerce order id unchanged. A fresh site starts at 1, and those ids have already been paid for by earlier runs on the same account, so it fails with `The order "14" has already been paid`. A long-lived store never collides, which is why this only ever bites a fresh instance. See `reserveOrderIdRange()`.

Ids and paths land in `tests/playwright/.fixtures.json`, which is generated and gitignored. It describes the site it was seeded against, so re-seed after switching sites.

## Specs that skip

Two conditions are environmental. Both skip with a printed reason rather than failing, and both still fail normally when the condition is met.

**Card journeys need a public HTTPS store.** 3D Secure sends the browser to the issuer and back, with the challenge framed over HTTPS. `http://localhost` satisfies neither half — the page is plain HTTP, and MONEI cannot reach the host — so the challenge never renders and the run waits for a thank you page that cannot arrive. Under wp-env the card specs therefore skip. Run them against a tunnelled or hosted HTTPS store. See `supportsThreeDs()` and `THREE_DS_SKIP_REASON` in `utils/env.js`.

The gate sits on each card spec's `describe`, so it takes the whole file with it. That includes the split field focus test, which pays for nothing and would run fine over HTTP — it skips only because it shares a file with the specs that cannot.

**The Bizum component test needs an IP MONEI offers Bizum to.** Bizum is Spain only, and MONEI filters an account's client payment methods by caller IP, so outside Spain the account is told it has no Bizum and the component correctly declines to mount. Nothing is wrong with the store: the WooCommerce payment method is unaffected, because availability there is decided in PHP. The spec asks MONEI the same question the component asks and skips only where Bizum is genuinely not on offer. See `isBizumOfferedHere()` in `utils/bizum.js`.

The Bizum **registration** test runs everywhere — it asks WordPress what the blocks integration registered, which no IP can change.

## WebMCP checkout tools

`specs/webmcp-checkout-tools-{blocks,classic}.spec.js` are the conformance scenarios of `docs/checkout-tools-contract.md` in MONEI/monei-js. They run in their own Playwright project, `webmcp`, which starts Chromium with `--enable-experimental-web-platform-features` for `document.modelContext`, with no retries:

```bash
pnpm test:e2e --project=webmcp
```

They use the released monei.js. Set `MONEI_JS_LOCAL` to a monei.js build file to test a change that is not released yet; `utils/monei-js-local.js` says how to build it.

Most scenarios use a fake MONEI key and put the store back after. The two per checkout that open the MONEI payment page, and the one per checkout that pays with a card, need the key the seed stores, and skip on a store that was not seeded. The card payment also skips without a public HTTPS store, as the card specs do.

## Screenshot comparisons

`specs/payment-methods-rendering.spec.js` photographs the payment methods at checkout — the card field in both layouts, with and without the save-card checkbox, focused and invalid, and the Bizum, PayPal, wallet and express components — and compares each against a committed PNG. It runs in its own Playwright project, `visual`, with no retries: a comparison that passes on the second attempt is nondeterministic, and a retry would hide that.

Each case asserts geometry before pixels — the mount container and its iframe both have to occupy real space. A component can mount as a well-formed iframe at 0px tall and pass every DOM check; the geometry assert names the box that collapsed, where a pixel diff only says "image differs".

**Baselines are macOS renders, and CI compares Linux renders against them.** Same convention as monei-js: one set of PNGs, `-darwin` in the name, and a tolerance (`threshold` 0.3, `maxDiffPixelRatio` 0.1 in `playwright.config.js`) that absorbs the drift between the two. The page text is a Google Fonts webfont and renders the same everywhere; the MONEI card iframes use the system-ui stack, which is San Francisco on a Mac and Ubuntu or DejaVu on the runner, and no font install closes that. The tolerance is sized for it. A per-test bump needs a comment saying what drift it absorbs.

**Baselines come from wp-env only.** `.wp-env.json` pins WordPress, WooCommerce and Storefront to the versions the readme says the plugin is tested with, and disables WordPress's own background updater, which would otherwise replace the pinned core the first time a page load runs cron. A docker-compose store on other versions renders differently for reasons that are not regressions, and a store behind a tunnel or CDN can serve a stale stylesheet and turn a real regression into a green run. Never regenerate from either.

To refresh after an intended change:

```bash
pnpm test:e2e:start
pnpm test:e2e -- --project=visual --update-snapshots=all
```

`all`, not `-u`: `-u` rewrites only the baselines that fail the tolerance, so a rendering change small enough to pass — a field's text moving one pixel — leaves the old picture committed and the new one never recorded. Then look at every changed PNG before committing it — the diff is the review. On CI a missing baseline fails the run instead of being written, so a new case has to arrive with its PNG.

The PayPal and wallet buttons are masked in their shots: the vendor draws them and changes the art on its own schedule, so only their box is asserted. The card fields are not masked — monei.js draws those, and a change there is one the merchant sees. Bumping the pinned WooCommerce or WordPress version is a deliberate change that refreshes the baselines with it.

## In CI

The `e2e` job in `.github/workflows/tests.yml` runs on a GitHub hosted runner: it builds the plugin, boots wp-env, seeds the store, and runs Playwright.

| Secret                  | Required | Value                                                 |
| ----------------------- | -------- | ----------------------------------------------------- |
| `MONEI_TEST_API_KEY`    | yes      | Test mode API key of the account the suite pays with. |
| `MONEI_TEST_ACCOUNT_ID` | no       | Cross-checked against that key.                       |

`MONEI_TEST_API_KEY` alone starts the job. Without it the job skips with a notice instead of failing, so a fork or a clone with no MONEI account behind it still gets a green run.

Because CI serves `http://localhost:8888`, the card specs and the Bizum component test skip there. What CI does gate is express checkout end to end with a real token, express amount verification both ways, the Bizum script registration, the WebMCP checkout tools on both checkouts (except the card payment), and the agent feed price basis (`agent-feed.spec.js`: under a 21 % rate and a tax-inclusive display, `price` and `sale_price` match `wc_get_price_to_display`).

To gate the card journeys as well, give the runner a publicly reachable HTTPS store — a tunnel step, or `MONEI_E2E_WP_DIR` and `MONEI_E2E_BASE_URL` pointing at staging.

Every push runs the Jest and PHPUnit jobs in the same workflow. Neither needs a MONEI account.

## Notes

The suite mutates global site state — card field layout, express settings, gateway enabled flags, the WooCommerce checkout page — so it runs single worker and non parallel, and each spec restores what it changed.
