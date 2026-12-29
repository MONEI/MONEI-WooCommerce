# Shared setup of the WebMCP wp-cli tests. Source it; it is not a test.
# It reads the base URL from $1, makes $work, and defines:
#   wp, wp_id      WP-CLI in the wp-env tests environment
#   php_list       a PHP array literal of its arguments
#   seed_fake_key  a fake MONEI test and live key on $account_id, with every payment method on
#   seed_payment_methods  the stored payment methods of both fake keys, from a PHP array literal
#   write_htaccess the WordPress rewrite rules when the tests WordPress has none
#   cleanup_common deletes the stored payment methods, what write_htaccess wrote and $work; call it from the
#                  script's cleanup
# The caller sets $test_name (the message prefix) and $account_id first.

base="${1:-http://localhost:8889}"
if [[ ! "$base" =~ ^http://[^/]+/?$ ]]; then
	echo "$test_name: the base URL must be http://host[:port], not $base" >&2
	exit 1
fi
base="${base%/}"
work="$(mktemp -d)"
htaccess=""
fake_test_key=pk_test_00000000000000000000000000000000
fake_live_key=pk_live_00000000000000000000000000000000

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
	wp option update monei_test_apikey "$fake_test_key" > /dev/null
	wp option update monei_test_accountid "$account_id" > /dev/null
	# Live too, so a test can switch the mode.
	wp option update monei_live_apikey "$fake_live_key" > /dev/null
	wp option update monei_live_accountid "$account_id" > /dev/null
	seed_payment_methods "array(
		'paymentMethods' => array( 'card', 'bizum', 'paypal', 'mbway', 'multibanco', 'applePay', 'googlePay' ),
		'metadata'       => array(
			'mbway'      => array( 'countries' => array( WC()->countries->get_base_country() ) ),
			'multibanco' => array( 'countries' => array( WC()->countries->get_base_country() ) ),
		),
	)"
}

# The next call is due in a day, so the gateways never call MONEI with a fake key.
seed_payment_methods() {
	wp eval "
		foreach ( $(php_list "$fake_test_key" "$fake_live_key") as \$api_key ) {
			update_option( 'monei_payment_methods_' . hash( 'sha256', \$api_key ), array(
				'list'       => $1,
				'list_at'    => time() + DAY_IN_SECONDS,
				'result'     => 'methods',
				'started_at' => time(),
				'answer_at'  => time(),
				'next_call'  => time() + DAY_IN_SECONDS,
			), false );
		}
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
	wp eval "
		foreach ( $(php_list "$fake_test_key" "$fake_live_key") as \$api_key ) {
			delete_option( 'monei_payment_methods_' . hash( 'sha256', \$api_key ) );
		}
	" > /dev/null || true
	if [ -n "$htaccess" ]; then
		rm -f "$htaccess"
	fi
	rm -rf "$work"
}
