#!/bin/sh
# Run in wp-env's CLI container, from the WordPress root (R-8.5).
set -eu

app=$1
slug=$2
kit=${0%/*}/..
case "$slug" in
	''|-*|plugin-check|*[!a-z0-9-]*) echo 'Plugin Check: PLUGIN_CHECK_SLUG no es válido.' >&2; exit 1 ;;
esac
case "$3" in
	0) warnings= ;;
	1) warnings=--ignore-warnings ;;
	*) echo 'Plugin Check: PLUGIN_CHECK_IGNORE_WARNINGS debe ser 0 o 1.' >&2; exit 1 ;;
esac
url=${4:-}
run_wp() {
	if [ -n "$url" ]; then
		wp --url="$url" "$@"
	else
		wp "$@"
	fi
}

snippets=$(php -- "$kit" "$app" <<'PHP'
<?php
	require $argv[1] . "/src/Build/Files.php";
	$manifest = json_decode( file_get_contents( $argv[2] . "/snippet-app.json" ), true, flags: JSON_THROW_ON_ERROR );
	$dir = SnippetAppKit\Build\Files::confined( $argv[2], $manifest["snippets"]["dir"] );
	if ( ! is_dir( $dir ) ) { exit( 1 ); }
	echo $dir;
PHP
)

# Never remove or shadow a plugin that was already present.
wrapper=wp-content/plugins/$slug
if [ -e "$wrapper.php" ] || [ -L "$wrapper.php" ] || ! mkdir "$wrapper"; then
	echo "Plugin Check: no se puede reservar el plugin $slug." >&2
	exit 1
fi
report=
cleanup() {
	rm -rf "$wrapper"
	if [ -n "$report" ]; then rm -f "$report"; fi
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM
report=$(mktemp)

state=$(run_wp plugin list --name=plugin-check --field=status --skip-update-check)
case "$state" in
	active|active-network) ;;
	inactive) run_wp plugin activate plugin-check >&2 ;;
	'') run_wp plugin install plugin-check --activate >&2 ;;
	*) echo "Plugin Check: estado desconocido de plugin-check ($state)." >&2; exit 1 ;;
esac

for file in "$snippets"/*.php; do
	if [ ! -f "$file" ] || [ -L "$file" ] || [ "${file##*/}" = "$slug.php" ]; then
		echo "Plugin Check: no se puede copiar $file al envoltorio." >&2
		exit 1
	fi
	cp "$file" "$wrapper/"
done
cat > "$wrapper/$slug.php" <<PHP
<?php
/**
 * Plugin Name: Snippets - $slug
 * Description: Temporary wrapper for checking snippets in wp-env.
 * Version: 0.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.3
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 */

defined( 'ABSPATH' ) || exit;
PHP

# Larger bundles exhaust WP-CLI's default memory while tokenizing. Only
# the analyzer needs the extra memory. Never combine diagnostics with stdout.
status=0
run_wp --exec='ini_set( "memory_limit", "1024M" );' plugin check "$slug" \
	--exclude-checks=plugin_readme,offloading_files --format=ctrf ${warnings:+"$warnings"} > "$report" || status=$?
php "$kit/scripts/check-plugin-report.php" "$status" "$report"
