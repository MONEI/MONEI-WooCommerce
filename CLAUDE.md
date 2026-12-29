# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

MONEI Payments for WooCommerce - Official WordPress plugin for accepting payments through MONEI's payment gateway. Supports Credit/Debit Cards, Apple Pay, Google Pay, Bizum, PayPal, and other payment methods.

## Development Commands

### Build & Development

```bash
# Install dependencies
composer install
pnpm install

# Build production assets (required after JS/CSS changes)
pnpm build

# Development build with watch mode
pnpm start

# Lint and fix code
pnpm lint:js-fix
pnpm lint:css-fix
```

### Release Process

```bash
# Create new release (automated versioning based on conventional commits)
pnpm release

# Test release without making changes
pnpm release --dry-run

# Manual version bump
pnpm release --increment patch   # 7.0.3 → 7.0.4
pnpm release --increment minor   # 7.0.3 → 7.1.0
pnpm release --increment major   # 7.0.3 → 8.0.0
```

`release-it` is configured in `.release-it.json`. It writes `CHANGELOG.md`
from the conventional commits, bumps the version in `.readme-template`,
`readme.txt`, `woocommerce-gateway-monei.php` and
`class-woocommerce-gateway-monei.php`, and regenerates `readme.txt` and
`README.md` through `scripts/generate-readme.js`. All of this goes into the
release commit, which it tags, before it publishes a GitHub release. The
release starts the WordPress.org deploy, which ships the tagged files, so the
readme must be regenerated before the tag. Nothing is published to npm.

**IMPORTANT**: All commits MUST follow conventional commit format:

-   `feat:` - New feature
-   `fix:` - Bug fix
-   `refactor:` - Code refactoring
-   `chore:` - Dependencies, build changes

Commits are validated by Husky + Commitlint.

## Docker Development Environment

The plugin is developed using Docker containers in `/Users/dmitriy/Work/woocommerce/`:

### Services

```bash
# Start all services
docker-compose up -d

# Stop all services
docker-compose down

# Restart WordPress (e.g., after config changes)
docker-compose restart wordpress

# View logs
docker-compose logs -f wordpress
```

**Containers**:

-   `wordpress` - WordPress site (http://localhost:8080)
-   `db` - MariaDB database
-   `phpmyadmin` - Database admin UI (http://localhost:8180)
-   `ngrok` - Public URL tunneling for webhooks/testing
-   `wp-cli` - WordPress CLI tool

### Plugin Development Setup

The plugin directory is mounted as a volume:

```yaml
- ./wp-content/plugins/MONEI-WooCommerce:/var/www/html/wp-content/plugins/MONEI-WooCommerce
```

**This means**:

-   Edit files in `/Users/dmitriy/Work/woocommerce/wp-content/plugins/MONEI-WooCommerce/`
-   Changes are immediately reflected in the WordPress container
-   No need to rebuild containers after code changes
-   Must run `pnpm build` after JS/CSS changes to regenerate assets

### WordPress Configuration

Debug mode is enabled in `docker-compose.yml`:

```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', true);
```

**Check errors**:

```bash
# View debug log
docker-compose exec wordpress cat /var/www/html/wp-content/debug.log

# Follow logs in real-time
docker-compose exec wordpress tail -f /var/www/html/wp-content/debug.log
```

### Database Access

-   **phpMyAdmin**: http://localhost:8180

    -   Server: `db`
    -   Username: `root`
    -   Password: `password`
    -   Database: `wordpress`

-   **Direct connection**:
    ```bash
    docker-compose exec db mysql -uroot -ppassword wordpress
    ```

### WP-CLI Usage

```bash
# Run WP-CLI commands
docker-compose exec wp-cli wp plugin list
docker-compose exec wp-cli wp user list
docker-compose exec wp-cli wp cache flush

# Install/activate plugins
docker-compose exec wp-cli wp plugin install woocommerce --activate
```

### Ngrok Public URLs

Ngrok provides a public HTTPS URL for local development (useful for webhooks and external payment testing). The WordPress site automatically redirects localhost to the ngrok URL.

Check ngrok URL: http://localhost:4040

### Common Docker Issues

**"Critical error" after code changes**:

1. Check debug log: `docker-compose exec wordpress cat /var/www/html/wp-content/debug.log`
2. Usually a PHP syntax error - fix the file and refresh
3. No container restart needed

**Plugin changes not appearing**:

1. Clear WordPress cache: `docker-compose exec wp-cli wp cache flush`
2. Rebuild assets: `pnpm build`
3. Check file permissions if needed

**Database reset**:

```bash
# Warning: This deletes all data
docker-compose down -v
docker-compose up -d
```

## Architecture

### PHP Structure (PSR-4 Autoloaded via `Monei\` namespace)

```
src/
├── Core/                          # Dependency injection container
│   ├── Container.php             # Container: id => factory closure
│   ├── ContainerProvider.php     # DI container singleton
│   └── container-definitions.php # Service definitions
├── Gateways/
│   ├── Abstracts/                # Base gateway classes
│   ├── PaymentMethods/           # Payment method implementations
│   │   ├── WCGatewayMoneiCC.php              # Credit Card
│   │   ├── WCGatewayMoneiBizum.php           # Bizum
│   │   ├── WCGatewayMoneiPaypal.php          # PayPal
│   │   └── WCGatewayMoneiAppleGoogle.php     # Apple/Google Pay
│   └── Blocks/                   # WooCommerce Blocks integration
│       ├── MoneiCCBlocksSupport.php
│       ├── MoneiBizumBlocksSupport.php
│       └── MoneiPaypalBlocksSupport.php
├── Repositories/
│   └── PaymentMethodsRepository.php # Calls MONEI for the payment methods and stores the answer
├── Services/
│   ├── ApiKeyService.php         # API key management
│   ├── PaymentMethodsService.php # Payment methods API integration
│   └── payment/                  # Payment processing services
├── Features/
│   └── Subscriptions/            # WooCommerce/YITH subscriptions support; RenewalPayment charges a renewal order
├── Settings/                      # MONEI settings page, connect flow, payment method notices
└── Templates/                     # Template rendering service
```

### JavaScript Architecture

**Classic Checkout** (assets/js/monei-\*-classic.js):

-   jQuery-based traditional checkout forms
-   Direct MONEI.js SDK integration
-   Files: `monei-cc-classic.js`, `monei-bizum-classic.js`, `monei-paypal-classic.js`, `monei-apple-google-classic.js`

**Block Checkout** (assets/js/monei-block-checkout-\*.js):

-   React-based WooCommerce Blocks checkout
-   Uses `wp.element` (React) and WooCommerce Blocks APIs
-   Shared components in `assets/js/components/` and `assets/js/helpers/`

**Build Process**:

-   Webpack via `@wordpress/scripts`
-   Source: `assets/js/*.js` and `assets/css/*.css`
-   Output: `public/js/*.min.js` and `public/css/*.css`
-   Auto-generated files in `public/` are gitignored

### Payment Method Settings

Each payment method has:

1. Settings file in `includes/admin/monei-*-settings.php` (returns array of WooCommerce settings fields)
2. Gateway class in `src/Gateways/PaymentMethods/WCGatewayMonei*.php` (handles payment processing)
3. Blocks support class in `src/Gateways/Blocks/Monei*BlocksSupport.php` (WooCommerce Blocks integration)
4. Classic JS in `assets/js/monei-*-classic.js`
5. Block JS in `assets/js/monei-block-checkout-*.js`
6. Container entries for the gateway and the blocks support class in `src/Core/container-definitions.php`
7. A `$container->get(...)` line in `add_gateways()` in `class-woocommerce-gateway-monei.php`
8. An entry in `PaymentMethodsService::GATEWAY_METHODS` (gateway ID => MONEI payment method), and a display name in `PaymentMethodFormatter::PAYMENT_METHODS`. Without the entry in the map, the checkout never shows the gateway

**JSON Style Configuration Pattern**:

-   Settings have `*_style` fields (e.g., `card_input_style`, `bizum_style`, `paypal_style`)
-   Defaults match PrestaShop plugin for consistency
-   Validation via `validate_*_style_field()` methods in gateway classes
-   Passed to JavaScript via `wp_localize_script()` and `json_decode()`
-   Applied to MONEI.js components (CardInput, Bizum, PayPal, PaymentRequest)

## Critical Patterns

### Adding/Modifying Payment Method Styles

1. **Settings File** (`includes/admin/monei-*-settings.php`):

    ```php
    'style_field' => array(
        'title'       => __( 'Component Style', 'monei' ),
        'type'        => 'textarea',
        'description' => __( 'JSON format...', 'monei' ),
        'default'     => '{"height": "42"}',
    ),
    ```

2. **Gateway Class Validation** (src/Gateways/PaymentMethods/WCGatewayMonei\*.php):

    ```php
    public function validate_style_field_field( $key, $value ) {
        if ( empty( $value ) ) {
            return $value;
        }
        json_decode( $value );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            WC_Admin_Settings::add_error( ... );
            return $this->get_option( 'style_field', '{"height": "42"}' );
        }
        return $value;
    }
    ```

3. **Pass to Classic JS**:

    ```php
    $style = $this->get_option( 'style_field', '{}' );
    wp_localize_script( 'script-handle', 'params', array(
        'style' => json_decode( $style ),
    ));
    ```

4. **Pass to Block Checkout** (src/Gateways/Blocks/\*BlocksSupport.php):

    ```php
    $style = $this->get_setting( 'style_field' ) ?? '{}';
    $data = array(
        'componentStyle' => json_decode( $style ),
    );
    ```

5. **Apply in JavaScript**:

    ```javascript
    // Classic
    monei.Component( {
    	style: params.style || {},
    } );

    // Block
    monei.Component( {
    	style: componentData.componentStyle || {},
    } );
    ```

### Dependency Injection

Services are registered as factory closures in `src/Core/container-definitions.php`. `Monei\Core\Container` resolves them. It does not implement PSR-11. Access a service via:

```php
$container = ContainerProvider::getContainer();
$service = $container->get( ServiceClass::class );
```

-   The container builds each id once and shares the instance.
-   Each id needs a hand-written closure. A new service, or a changed constructor, needs a matching edit in `container-definitions.php`. `ContainerTest` fails when a requested id has no entry.
-   `composer phpstan:container` runs PHPStan level 5 on `container-definitions.php`. Level 5 checks the constructor argument types in the closures. `composer lint` and CI run it. The pre-commit hook does not run it. It is a separate script because it must not get the file arguments from lint-staged.
-   Production dependencies must not add a global namespace. Only `Monei\` is permitted. `VendorNamespaceTest` checks `composer.lock` and the SDK classmap. A classmap or files entry is permitted only by exact path in `VendorNamespaceTest::ALLOWED`. Reason: another plugin can load an older copy of a global package first (SUP26001134: a plugin that ships psr/container 1.0.0, reported with WP Rocket 3.10.x).

### WooCommerce Blocks Integration

Block checkout payment methods must implement:

-   `is_active()` - Check if the payment method is enabled in the settings. WooCommerce calls it on every page, so it must not read the payment methods from MONEI
-   `get_payment_method_script_handles()` - Register JS assets
-   `get_payment_method_data()` - Pass data to React component

### MONEI SDK Integration

-   PHP SDK: `monei/monei-php-sdk` (Composer)
-   JS SDK: Loaded via `https://js.monei.com/v3/monei.js`
-   Components: CardInput, Bizum, PayPal, PaymentRequest (Apple/Google Pay)
-   Build each MONEI client that calls the API through `MoneiSdkClientFactory`. It checks the API key format. Code that catches an exception of a MONEI call for the payment methods logs only its class and code.

### Stored Payment Methods

-   `PaymentMethodsRepository` stores one entry for each API key, in the option `monei_payment_methods_<SHA-256 of the key>`.
-   Never read the list in a gateway constructor: pages without a checkout also build the gateways, and a read can call MONEI.
-   `getPaymentMethods()` is for the checkout: it gives the stored list, and calls MONEI only when a call is due. An admin page that says whether a method is on uses `refresh()`. A settings save or a gateway switch uses `refreshAfterSave()`.
-   Take the merchant text for an answer from `PaymentMethodNotices::getText()`, and the style of its notice from `getNoticeType()`. The refresh button uses `getRefreshText()` and `getRefreshNoticeType()`.
-   Never change the `enabled` setting of a gateway because of an answer of MONEI.

### MONEI Customers

-   `src/Services/CustomerService.php` links the MONEI payments of logged-in buyers to a MONEI customer. It deletes at MONEI when a saved card or a user is deleted or erased.
-   The cross-platform contract `docs/plans/20261105-monei-customers-api-contract.md` (not in git) sets the behavior. The Magento and PrestaShop plugins use the same contract. Do not change the behavior without a new contract version.
-   Mapping: user meta `_monei_customer_{accountId}_{test|live}` holds the MONEI customer ID. Test and live can have the same account ID, so the key always holds the mode.
-   An extra SDK client (for a key that is not the main key) must get its own `new \Monei\Configuration()`. `MoneiClient` writes its key into its configuration, and the main client uses the shared default configuration. Use `MoneiSdkClientFactory::get_client_for_mode()`.
-   Customer errors never stop a payment or a delete: every customer code path catches `\Throwable`.

### MONEI Agent Checkout

-   `src/Services/agent/` serves the AgentShop quote, order and product feed. `docs/plans/20261130-agent-shop-contract.md` sets the behaviour, and the PrestaShop and Magento plugins use the same file. Do not change the behaviour without a new contract version.
-   Feed price rule: compare the regular and the charged display price in minor units with `AgentCatalog::minor()`, never with `is_on_sale()`. A feed amount must equal what `AgentCatalog::calculate()` charges.
-   Modules: `AgentRoutes` (the signed `agent.quote` and `agent.order` routes and the feed routes), `AgentSignature` (the signature check), `AgentCatalog` (quote lines and totals), `AgentOrder` (the order rules and the payment callback decision), `AgentAttempts` with `AgentLock` (the attempt table and its lock), `AgentFeed` (the feed file and its cache) and `AgentRegistration` (the AgentShop registration).
-   The contract file is a byte copy of the file in MONEI/common. Never edit it here. Check it with `cmp` against the common file.
-   Only the verified IPN pays an agent order: `WC_Monei_IPN` applies the payment status only when `AgentOrder::handle_callback()` allows it. The buyer's return to `completeUrl` never pays it.
-   A success of an earlier attempt pays the order only when that attempt's stored amount, currency and lines fingerprint (order meta `_monei_agent_lines_<attempt>`) equal the live order. Otherwise the order goes on-hold with a note.
-   Feed routes: `{home path}/monei-agent-feed.jsonl.gz` and `{home path}/index.php/monei-agent-feed.jsonl.gz`, matched in `parse_request` at priority 0. `?wc-api=monei_agent_feed` is a deprecated alias with the same body.
-   Supported currencies: EUR, USD, GBP, CHF, SEK, DKK and PLN. A shop in JPY or JOD gets `total_changed` on each order.

## Testing

Run the PHP unit tests with `composer test`. They do not need WordPress.

`tests/wp-cli/` holds the checks that need a real WordPress: the attempt table, the redirect, the gateway switch, the stored payment methods, the YITH renewal, the result of a renewal, the express order of a subscription, the unknown values of MONEI and the feed URLs. Run them in the wp-env tests environment only, never `cli`: the dev environment serves the tunnel shop, and the checks drop tables, change the MONEI settings, seed options and write a rewrite `.htaccess` when the tests WordPress has none. Activate WooCommerce and the plugin first: `pnpm exec wp-env run tests-cli wp plugin activate woocommerce "$(basename "$PWD")"`. Then run a PHP check with `pnpm exec wp-env run tests-cli --env-cwd=wp-content/plugins/"$(basename "$PWD")" wp eval-file tests/wp-cli/<check>.php`, and the feed check with `tests/wp-cli/agent-feed.sh http://localhost:8889`. The `wp-cli` job of `.github/workflows/tests.yml` runs them all.

WooCommerce Blocks checkout requires testing in WordPress with WooCommerce Blocks plugin activated. Classic checkout works with standard WooCommerce.

## Code Quality & Linting

### Overview

The project uses automated linting and static analysis tools with git hooks for an optimized developer workflow:

-   **Code Formatting**: Prettier (via `@wordpress/scripts`) - Auto-formats JS, CSS, JSON, YAML, Markdown
-   **JavaScript/CSS**: ESLint + Stylelint (via `@wordpress/scripts`)
-   **PHP Code Style**: PHPCS (WordPress Coding Standards) + PHPCBF (auto-fixer)
-   **PHP Static Analysis**: PHPStan Level 4 (type checking, bug detection)
-   **Git Hooks**: Husky + lint-staged for automatic fixing on commit
-   **Commit Messages**: Commitlint (conventional commits validation)

### Automated Workflow (Git Hooks)

**Pre-commit Hook**:

-   Runs `lint-staged` to auto-fix and validate staged files
-   Prettier: Auto-formats JS, CSS, JSON, YAML, Markdown
-   PHP: `phpcbf` (auto-fixes code style) + `phpstan` (static analysis)
-   JavaScript: `eslint --fix` (auto-fixes linting errors)
-   CSS: `stylelint --fix` (auto-fixes style errors)
-   **Result**: All fixable issues corrected, type errors caught immediately

**Commit-msg Hook** (instant):

-   Validates commit message follows conventional commits format
-   Types: `feat:`, `fix:`, `docs:`, `refactor:`, `chore:`, etc.
-   **Result**: Invalid commit messages are rejected

**Pre-push Hook** (instant):

-   **Branch Protection**: Blocks direct pushes to `master`/`main`
-   **Result**: Enforces feature branch workflow

### Running Linters Manually

```bash
# Auto-fix all issues at once (recommended workflow)
pnpm lint:fix

# Individual auto-fixers
pnpm format           # Auto-format JS, CSS, JSON, YAML, Markdown
pnpm lint:js-fix      # Fix JavaScript
pnpm lint:css-fix     # Fix CSS
pnpm lint:php:fix     # Fix PHP code style (phpcbf)

# Linters only (no auto-fix)
pnpm lint             # Check all (formatting + JS + CSS + PHP + PHPStan)
pnpm format:check     # Check formatting without fixing
pnpm lint:js          # Check JavaScript
pnpm lint:css         # Check CSS
pnpm lint:php         # Check PHP (PHPCS + PHPStan)
pnpm lint:php:phpcs   # Check PHP code style only
pnpm lint:php:phpstan # Check PHP static analysis only
composer phpstan:container  # PHPStan level 5 on container-definitions.php
```

### Developer Workflow

**Recommended workflow for best experience:**

1. **Make your changes** in the codebase
2. **Before staging**: Run `pnpm lint:fix` to auto-fix all issues
3. **Stage your files**: `git add <files>`
4. **Commit**: `git commit -m "feat: your message"`
    - Pre-commit hook auto-fixes staged files
    - Pre-commit hook runs PHPStan to catch type errors
    - Commit-msg hook validates message format
5. **Push**: `git push`
    - Pre-push hook checks branch protection

**If commit fails (PHPStan errors)**:

-   Fix the type errors reported by PHPStan
-   Stage the fixes: `git add <files>`
-   Commit again

**Why this is better**:

-   Type errors are caught at commit time, not push time
-   Every commit in git history is guaranteed to be type-safe
-   No need to fix and re-commit after a failed push

### Configuration Files

-   **`.lintstagedrc.json`** - Auto-fix configuration for staged files
-   **`.husky/pre-commit`** - Runs lint-staged on commit
-   **`.husky/commit-msg`** - Validates commit messages
-   **`.husky/pre-push`** - Runs PHPStan + branch protection
-   **`.prettierrc.js`** - Code formatting rules (extends WordPress standards)
-   **`.prettierignore`** - Excludes build/vendor from formatting
-   **`.eslintrc.js`** - JavaScript linting rules
-   **`.eslintignore`** - Excludes `public/` from JS linting
-   **`.stylelintignore`** - Excludes `public/` from CSS linting
-   **`phpcs.xml`** - PHP code style rules (WordPress standards)
-   **`phpstan.neon`** - PHP static analysis configuration (Level 4)
-   **`commitlint.config.js`** - Commit message validation

### PHPStan Configuration

**Configuration**: `phpstan.neon`

-   Level 4 analysis (good balance of strictness vs. WordPress compatibility)
-   `src/Core/container-definitions.php` also gets a level-5 check (`composer phpstan:container`)
-   WordPress/WooCommerce stubs for function/class definitions
-   MONEI SDK scanning for type information
-   Bootstrap file (`tests/phpstan-bootstrap.php`) for plugin constants and legacy classes

**Key Ignores**:

-   WordPress action callbacks can return values (WordPress ignores them)
-   Missing generic types (common WordPress pattern)
-   Dynamic properties (WordPress pattern)

**Running on specific files**:

```bash
composer phpstan -- src/Gateways/PaymentMethods/WCGatewayMoneiCC.php
```

### PHPCS WordPress Coding Standards

**Configuration**: `phpcs.xml`

-   WordPress-Core ruleset
-   PSR-4 autoloading compatibility
-   Tabs for indentation (WordPress standard)
-   File naming follows WordPress conventions
-   Files checked: `src/` and `includes/`
-   Ignores warnings (only errors fail the build)

**Auto-fixing issues**:

```bash
# Fix all files in src/
composer phpcbf

# Fix specific file
composer phpcbf -- src/Gateways/PaymentMethods/WCGatewayMoneiCC.php
```

### Git Hooks Best Practices

**CRITICAL**: NEVER use `--no-verify` to bypass git hooks!

-   Git hooks auto-fix issues and catch errors before they reach the repository
-   If a hook fails, fix the actual errors instead of bypassing the check
-   Using `--no-verify` can introduce bugs and break the build
-   Pre-commit is fast (~0.9s) and only checks/fixes staged files
-   Never skip the hook with `HUSKY=0` either.

**Branch Protection**:

-   Direct pushes to `master`/`main` are automatically blocked
-   Always work in feature branches: `git checkout -b feat/my-feature`
-   Create pull requests for code review before merging to master

**Performance**:

-   lint-staged only processes staged files, not the entire codebase
-   PHPStan analyzes only staged PHP files and their dependencies. A staged `AgentContractTest.php` is analyzed with `AgentWooFixture.php`, which defines its WooCommerce classes, and a staged `CustomerServiceTest.php` with `WordPressFixture.php`, which defines its logger and options
-   Pre-push hook is instant (only branch check)

### Common PHPStan Errors & Fixes

#### 1. Missing Namespace Backslash

**Error**: `Class "Monei\Gateways\PaymentMethods\WC_Admin_Settings" not found`

**Fix**: Add leading backslash for global classes:

```php
// Wrong
WC_Admin_Settings::add_error();

// Correct
\WC_Admin_Settings::add_error();
```

#### 2. Undefined Method on Interface

**Error**: `Call to an undefined method Interface::method()`

**Fix**: Add method to interface definition:

```php
interface MyInterface {
    public function missing_method(): bool;
}
```

#### 3. Parameter Type Mismatch

**Error**: `Parameter $value (null) should be compatible with (string)`

**Fix**: Update docblock to allow null:

```php
/**
 * @param string|null $value
 */
public function method( $value = null ) {
```

#### 4. Outdated SDK References

**Error**: `Class "OpenAPI\Client\Model\Payment" not found`

**Fix**: Update to current SDK namespace:

```php
// Old SDK v1.x
use OpenAPI\Client\Model\Payment;

// New SDK v2.x+
use Monei\Model\Payment;
```

### Bootstrap File (`tests/phpstan-bootstrap.php`)

Defines constants and legacy classes for PHPStan static analysis:

-   Plugin constants (MONEI_VERSION, MONEI_GATEWAY_ID, etc.)
-   Helper functions (WC_Monei(), monei_price_format(), etc.)
-   Legacy classes from includes/ (WC_Monei_IPN, WC_Monei_Logger)

**When to update**:

-   Adding new plugin constants
-   Adding new global helper functions
-   PHPStan reports "Constant/Function not found" errors

### WordPress-Specific Patterns

PHPStan configuration accounts for WordPress patterns:

1. **Global Functions**: WordPress/WooCommerce functions defined via stubs
2. **Dynamic Properties**: WordPress objects often have dynamic properties (ignored)
3. **Action/Filter Returns**: WordPress actions can have return values (they're ignored by WordPress core)
4. **Type Hints**: WordPress rarely uses strict typing (we use PHPDoc for static analysis)

### Best Practices

1. **Always run linters** before committing:

    ```bash
    pnpm lint
    ```

2. **Fix auto-fixable issues** first:

    ```bash
    composer phpcbf
    pnpm lint:js-fix
    ```

3. **Check pre-commit hook** is working:

    ```bash
    chmod +x .husky/pre-commit
    ```

4. **Add type hints** where possible (helps PHPStan):

    ```php
    public function process_payment( int $order_id ): array {
    ```

5. **Update docblocks** when changing method signatures:
    ```php
    /**
     * @param string|null $value
     * @return \Monei\Model\Payment
     * @throws \Monei\ApiException
     */
    ```

### Memory Issues with PHPStan

If PHPStan runs out of memory:

```bash
# Already configured in composer.json with 1GB
composer phpstan

# Manual override if needed
vendor/bin/phpstan analyse --memory-limit=2G
```

**Configuration**: `phpstan.neon` uses single process mode and 1GB memory limit to prevent crashes.

## Common Tasks

### After modifying JavaScript:

```bash
pnpm build
```

### After adding or changing a translatable text:

```bash
pnpm i18n:update   # template, then the .po files, then the local .mo files
```

Then fill the empty `msgstr` entries in each `languages/monei-*.po` and commit the `.pot` and `.po` files. WordPress reads only `.mo` files. They are not in git: the release workflow builds them into the package.

### After modifying settings or gateway classes:

If payment methods don't appear, click **Refresh payment methods** in **WooCommerce → Settings → MONEI Settings**. It asks MONEI now and shows the answer. To remove what is stored, find the options with `wp option list --search='monei_payment_methods_*'` and delete them with `wp option delete`.

### PrestaShop Parity:

When adding features, check PrestaShop plugin at `/Users/dmitriy/Work/prestashop/modules/monei/` for consistency in defaults and behavior.
