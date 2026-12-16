#!/usr/bin/env bash
# Contract test 20 over real HTTP: each feed URL answers the gzip file that nothing compresses or caches again.
# It seeds the agent options the feed needs, then deletes them. It writes the WordPress rewrite `.htaccess` for the
# bare path when the tests WordPress has none, then deletes it. Run it in the wp-env tests environment only,
# never `cli`: the dev environment serves the tunnel shop. Activate WooCommerce and the plugin first.
#
# Run: tests/wp-cli/agent-feed.sh [base URL, default http://localhost:8889]
set -euo pipefail

base="${1:-http://localhost:8889}"
if [[ ! "$base" =~ ^http://([^/:]+)(:([0-9]+))?/?$ ]]; then
	echo "agent feed: the base URL must be http://host[:port], not $base" >&2
	exit 1
fi
host="${BASH_REMATCH[1]}"
port="${BASH_REMATCH[3]:-80}"
base="${base%/}"
hostport="${base#http://}"
work="$(mktemp -d)"
wp() { pnpm exec wp-env run tests-cli wp "$@" > /dev/null; }
# The tests WordPress root on the host: the container user may not write it, the host user does.
install="$(pnpm exec wp-env status --json 2> /dev/null | node -p 'JSON.parse(require("fs").readFileSync(0)).installPath')"
root=""
for dir in "$install"/tests-*/; do
	if [ -f "$dir/wp-load.php" ]; then
		root="${dir%/}"
	fi
done
htaccess=""
cleanup() {
	wp option delete monei_agent_enabled monei_agent_registration_test || true
	wp transient delete monei_agent_feed || true
	wp transient delete monei_agent_feed_stale || true
	if [ -n "$htaccess" ]; then
		rm -f "$htaccess"
	fi
	rm -rf "$work"
}

if [ -z "$root" ]; then
	echo "agent feed: no tests WordPress root under $install" >&2
	exit 1
fi
# The feed serves the registration of the active mode, and the script seeds the test one only.
if pnpm exec wp-env run tests-cli wp option get monei_apikey_mode 2> /dev/null | tr -d '\r' | grep -qx live; then
	echo "agent feed: monei_apikey_mode is live; this script only seeds a shop in test mode" >&2
	exit 1
fi
for option in monei_agent_enabled monei_agent_registration_test; do
	if wp option get "$option" 2> /dev/null; then
		echo "agent feed: $option exists; this script only seeds a shop without agent options" >&2
		exit 1
	fi
done
trap cleanup EXIT
wp option update monei_agent_enabled yes
wp option update monei_agent_registration_test '{"agentShopId":"00000000-0000-4000-8000-0000000000f0","enabled":true}' --format=json
wp transient delete monei_agent_feed || true
if [ ! -e "$root/.htaccess" ]; then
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
fi

fails=()
header() { { grep -i "^$1:" "$2" || true; } | tail -n 1 | cut -d' ' -f2- | tr -d '\r'; }
status() { head -n 1 "$1" | cut -d' ' -f2; }
# curl -I never reads a body, so HEAD goes out raw over HTTP/1.0: the server closes after its answer.
raw_head() {
	exec 3<> "/dev/tcp/$host/$port"
	printf 'HEAD %s HTTP/1.0\r\nHost: %s\r\n\r\n' "$1" "$hostport" >&3
	cat <&3 > "$2"
	exec 3<&-
}

for url in "$base/monei-agent-feed.jsonl.gz" "$base/index.php/monei-agent-feed.jsonl.gz" "$base/?wc-api=monei_agent_feed"; do
	curl -s -H 'Accept-Encoding: gzip' -D "$work/get" -o "$work/body" "$url"
	[ "$(status "$work/get")" = 200 ] || fails+=("$url GET answers $(status "$work/get")")
	[ "$(header Content-Type "$work/get")" = application/gzip ] || fails+=("$url Content-Type is $(header Content-Type "$work/get")")
	[ "$(header Cache-Control "$work/get")" = 'public, max-age=60' ] || fails+=("$url Cache-Control is $(header Cache-Control "$work/get")")
	for name in Content-Encoding Expires Pragma; do
		[ -z "$(header "$name" "$work/get")" ] || fails+=("$url sends $name")
	done
	gzip -dc "$work/body" > /dev/null 2>&1 || fails+=("$url body does not gunzip")

	raw_head "${url#"$base"}" "$work/head"
	[ "$(awk 'body { print } /^\r$/ { body = 1 }' "$work/head" | wc -c)" -eq 0 ] || fails+=("$url HEAD has a body")
	[ "$(status "$work/head")" = 200 ] || fails+=("$url HEAD answers $(status "$work/head")")
	[ "$(header Content-Length "$work/head")" = "$(header Content-Length "$work/get")" ] || fails+=("$url HEAD Content-Length differs from GET")

	curl -s -X POST -D "$work/post" -o /dev/null "$url"
	[ "$(status "$work/post")" = 405 ] || fails+=("$url POST answers $(status "$work/post")")
	[ "$(header Cache-Control "$work/post")" = no-store ] || fails+=("$url POST Cache-Control is $(header Cache-Control "$work/post")")
done

if [ ${#fails[@]} -gt 0 ]; then
	printf 'agent feed: %s\n' "${fails[@]}" >&2
	exit 1
fi
echo 'agent feed: every URL answers the gzip file; HEAD has no body; POST answers 405'
