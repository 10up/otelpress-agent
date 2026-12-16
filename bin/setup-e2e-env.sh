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

# The OpenTelemetry PHP extension, which provides the database, file, and outgoing
# request spans. Set OPA_E2E_EXTENSION=1 to test with it; it is off by default.
# The tests-wordpress image allows sudo and ships the tools PECL needs.
INI="/usr/local/etc/php/conf.d/docker-php-ext-opentelemetry.ini"
if [ "${OPA_E2E_EXTENSION:-0}" = "1" ]; then
	npx wp-env run tests-wordpress -- sh -c "
		set -e
		ls /usr/local/lib/php/extensions/*/opentelemetry.so > /dev/null 2>&1 || sudo pecl install opentelemetry > /tmp/pecl.log 2>&1 || { tail -20 /tmp/pecl.log; exit 1; }
		echo 'extension=opentelemetry' | sudo tee $INI > /dev/null
		sudo apache2ctl graceful 2> /dev/null
	"
	echo "OpenTelemetry PHP extension: enabled"
else
	npx wp-env run tests-wordpress -- sh -c "
		if [ -f $INI ]; then sudo rm $INI; sudo apache2ctl graceful 2> /dev/null; fi
	"
	echo "OpenTelemetry PHP extension: disabled"
fi

run wp rewrite structure '/%postname%/' --hard
run sh -c ': > /var/www/html/wp-content/debug.log'

echo "The tests site is ready at http://localhost:8889"
