#!/usr/bin/env bash
#
# Runs WordPress.org's Plugin Check on the built plugin, in a site of its own.
# Run `make plugin-check`, which builds the plugin first.
#
# The results go in plugin-check.csv (override: PLUGIN_CHECK_CSV=path). Plugin
# Check exits with 0 when it finds errors, so this exits with 1 if there are any
# results. The slug comes from release.config.json and the site from
# .wp-env.plugin-check.json, so that this file can be the same in every plugin.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

CSV="${PLUGIN_CHECK_CSV:-plugin-check.csv}"
SLUG="$(node -p 'JSON.parse( fs.readFileSync( "release.config.json" ) ).slug')"
# Results that can't be fixed, such as the names of public hooks. Optional.
IGNORE_CODES="$(node -p '( JSON.parse( fs.readFileSync( "release.config.json" ) ).pluginCheckIgnoreCodes || [] ).join()')"

wp_env() {
	# An exported WP_ENV_PORT is for the development site.
	env -u WP_ENV_PORT node_modules/.bin/wp-env --config=.wp-env.plugin-check.json "$@"
}

# The build replaces the folder the site mounts, and containers that are already
# running would keep the old one. It exits with 1 if the site was never created.
wp_env stop >/dev/null 2>&1 || true
trap 'wp_env stop >/dev/null 2>&1 || true' EXIT

# --update gets the latest Plugin Check and WordPress, as WordPress.org uses.
wp_env start --update

# --require is needed for the checks that run the plugin, not only read its code.
wp_env run cli wp plugin check "$SLUG" --format=strict-csv \
	--fields=file,line,column,type,code,message,docs \
	${IGNORE_CODES:+--ignore-codes="$IGNORE_CODES"} \
	--require=./wp-content/plugins/plugin-check/cli.php > "$CSV"

# With only ignored results there is no success message, just the line of headings.
if grep -q '^Success: Checks complete' "$CSV" || [ "$(cat "$CSV")" = "file,line,column,type,code,message,docs" ]; then
	echo "Plugin Check found no errors or warnings${IGNORE_CODES:+, apart from the ones ignored in release.config.json}."
	exit 0
fi

cat "$CSV"
echo "Plugin Check found problems, or didn't finish. Its output is in $CSV" >&2
exit 1
