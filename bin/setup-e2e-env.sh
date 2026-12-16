#!/bin/sh
# Finishes the installation inside the wp-env tests site, following the README.
# The plugin and the loader symlink come from the .wp-env.json mappings; this
# script adds the bootstrap line to wp-config.php.
# Safe to run more than once.

set -e

run() {
	npx wp-env run tests-cli -- "$@"
}

run sh -c 'grep -q "otelpress-agent/bootstrap.php" /var/www/html/wp-config.php || sed -i "s#^require_once ABSPATH . .wp-settings.php.;#require_once __DIR__ . \"/wp-content/mu-plugins/otelpress-agent/bootstrap.php\";\n&#" /var/www/html/wp-config.php'

run sh -c 'grep -q "otelpress-agent/bootstrap.php" /var/www/html/wp-config.php' || {
	echo "Could not add the bootstrap line to wp-config.php." >&2
	exit 1
}

run wp rewrite structure '/%postname%/' --hard
run sh -c ': > /var/www/html/wp-content/debug.log'

echo "The tests site is ready at http://localhost:8889"
