# Shared setup of the WebMCP wp-cli tests. Source it; it is not a test.
# It reads the base URL from $1, makes $work, and defines:
#   wp, wp_id      WP-CLI in the wp-env tests environment
#   php_list       a PHP array literal of its arguments
#   seed_fake_key  a fake MONEI test and live key on $account_id, with its cached payment methods
#   write_htaccess the WordPress rewrite rules when the tests WordPress has none
#   cleanup_common deletes what write_htaccess wrote and $work; call it from the script's cleanup
# The caller sets $test_name (the message prefix) and $account_id first.

base="${1:-http://localhost:8889}"
if [[ ! "$base" =~ ^http://[^/]+/?$ ]]; then
	echo "$test_name: the base URL must be http://host[:port], not $base" >&2
	exit 1
fi
base="${base%/}"
work="$(mktemp -d)"
htaccess=""

# After `--`, so wp-env's own option parser leaves flags like `--format=json` to WP-CLI.
wp() {
	local status=0
	pnpm exec wp-env run tests-cli wp -- "$@" 2> "$work/wp-error" | tr -d '\r' || status=$?
	if [ "$status" -ne 0 ]; then
		echo "$test_name: wp $1 $2 failed: $(grep -v '^[ℹ✔]' "$work/wp-error" | grep . | tail -n 2 | tr '\n' ' ')" >&2
	fi
	return "$status"
}
# wp-env prints a blank line before the output.
wp_id() { wp "$@" | tr -d '[:space:]'; }
php_list() { printf "array( %s )" "$(printf "'%s', " "$@")"; }

seed_fake_key() {
	wp option update monei_apikey_mode test > /dev/null
	wp option update monei_test_apikey pk_test_00000000000000000000000000000000 > /dev/null
	wp option update monei_test_accountid "$account_id" > /dev/null
	# Live on the same account, so the same cached payment methods make the gateways available in live mode.
	wp option update monei_live_apikey pk_live_00000000000000000000000000000000 > /dev/null
	wp option update monei_live_accountid "$account_id" > /dev/null
	wp option delete monei_payment_methods_backoff > /dev/null || true
	# With the cached answer the gateways never call MONEI with the fake key.
	wp eval "
		\$country = WC()->countries->get_base_country();
		\$data    = array(
			'paymentMethods' => array( 'card', 'bizum', 'paypal', 'mbway', 'multibanco', 'applePay', 'googlePay' ),
			'metadata'       => array(
				'mbway'      => array( 'countries' => array( \$country ) ),
				'multibanco' => array( 'countries' => array( \$country ) ),
			),
		);
		\$until = time() + DAY_IN_SECONDS;
		update_option( 'monei_payment_methods_cache', array(
			md5( '$account_id' ) => array( 'data' => \$data, 'fresh_until' => \$until, 'usable_until' => \$until ),
		), false );
	" > /dev/null
}

write_htaccess() {
	local install root="" dir
	install="$(pnpm exec wp-env status --json 2> /dev/null | node -p 'JSON.parse(require("fs").readFileSync(0)).installPath')"
	for dir in "$install"/tests-*/; do
		if [ -f "$dir/wp-load.php" ]; then
			root="${dir%/}"
		fi
	done
	if [ -z "$root" ]; then
		echo "$test_name: no tests WordPress root under $install" >&2
		exit 1
	fi
	if [ -e "$root/.htaccess" ]; then
		return
	fi
	htaccess="$root/.htaccess"
	cat > "$htaccess" << 'EOF'
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
EOF
}

cleanup_common() {
	if [ -n "$htaccess" ]; then
		rm -f "$htaccess"
	fi
	rm -rf "$work"
}
