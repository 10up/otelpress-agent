# OtelPress Agent

[![Support Level](https://img.shields.io/badge/support-active-green.svg)](#support-level) [![GPL-2.0-or-later License](https://img.shields.io/github/license/10up/otelpress-agent.svg)](https://github.com/10up/otelpress-agent/blob/develop/LICENSE.md)

[![E2E Tests](https://github.com/10up/otelpress-agent/actions/workflows/e2e.yml/badge.svg)](https://github.com/10up/otelpress-agent/actions/workflows/e2e.yml) [![Test](https://github.com/10up/otelpress-agent/actions/workflows/test.yml/badge.svg)](https://github.com/10up/otelpress-agent/actions/workflows/test.yml) [![Linting](https://github.com/10up/otelpress-agent/actions/workflows/lint.yml/badge.svg)](https://github.com/10up/otelpress-agent/actions/workflows/lint.yml)

> OpenTelemetry instrumentation agent for WordPress

## Overview

OtelPress Agent brings observability to WordPress through OpenTelemetry integration. 
It provides automatic instrumentation of WordPress requests, database queries, hooks, HTTP calls, file I/O, and more - all with minimal performance impact.

**Key Features:**

- **Automatic Request Tracing** - Every HTTP request becomes a trace with complete context
- **Database Query Monitoring** - Track slow queries with full SQL and execution time
- **Hook Performance** - Monitor WordPress hook execution with automatic slow hook detection
- **File I/O Tracking** - Identify expensive file operations
- **HTTP Request Tracking** - Monitor external API calls and their performance
- **Error Tracking** - Capture PHP errors and exceptions with full context
- **Debug Cookie Mode** - Test configuration changes without affecting production
- **Admin Bar Integration** - Real-time performance stats visible to administrators
- **Flexible Configuration** - Control instrumentation depth via wp-config.php or debug mode
- **OTLP Compatible** - Works with any OpenTelemetry collector (SigNoz, Jaeger, Tempo, Honeycomb, etc.)

## Requirements

- **WordPress:** 6.0 or higher
- **PHP:** 8.2 or higher
- **PHP Extensions:**
  - `opentelemetry` PHP extension (optional but recommended for low-level instrumentation)
- **OpenTelemetry Collector:** Any OTLP-compatible backend
  - [SigNoz](https://signoz.io/)
  - [Jaeger](https://www.jaegertracing.io/)
  - [Grafana Tempo](https://grafana.com/oss/tempo/)
  - [Honeycomb](https://www.honeycomb.io/)
  - Any other OTLP endpoint

## Installation

OtelPress Agent must be installed as a must-use plugin (mu-plugin), so it can instrument WordPress before it fully loads.

### 1. Install as Must-Use Plugin

Every [release](https://github.com/10up/otelpress-agent/releases) has an `otelpress-agent.zip` file attached, with all dependencies included. Run the commands below from the WordPress root directory, replacing `1.0.2` with the latest release:

```bash
pushd wp-content/mu-plugins
curl -fsSLO https://github.com/10up/otelpress-agent/releases/download/1.0.2/otelpress-agent.zip
unzip -q otelpress-agent.zip
rm otelpress-agent.zip
ln -s otelpress-agent/otelpress-agent-loader.php otelpress-agent-loader.php
popd
```

The last command before `popd` creates a symlink to the plugin's loader file, as WordPress does not load plugins from subdirectories of `mu-plugins`.

To run the plugin from source instead, see [CONTRIBUTING.md](CONTRIBUTING.md).

### 2. Add Bootstrap to wp-config.php

Add this code to `wp-config.php` **BEFORE** the line `require_once ABSPATH . 'wp-settings.php';`:

```php
// Load OtelPress Agent early for complete instrumentation
if ( file_exists( __DIR__ . '/wp-content/mu-plugins/otelpress-agent/bootstrap.php' ) ) {
    require_once __DIR__ . '/wp-content/mu-plugins/otelpress-agent/bootstrap.php';
}
```

### 3. Configure Core Settings

Add your OpenTelemetry collector endpoint to `wp-config.php`:

```php
// Required: OTLP collector endpoint
define( 'WP_OTEL_ENDPOINT', 'http://localhost:4318' );

// Required: Service name to identify this WordPress installation
define( 'WP_OTEL_SERVICE_NAME', 'my-wordpress-site' );

// Optional: Environment name (defaults to WP_ENVIRONMENT_TYPE)
define( 'WP_OTEL_ENVIRONMENT', 'production' );
```

### 4. Install PHP Extension (Optional but Recommended)

For low-level instrumentation (file I/O, database queries), install the OpenTelemetry PHP extension:

```bash
pecl install opentelemetry
```

Add to your `php.ini`:

```ini
extension=opentelemetry.so
```

Restart PHP-FPM/Apache after installing.

## Configuration

### Feature Flags

Control which features are active:

```php
// Core features (enabled by default)
define( 'WP_OTEL_ENABLE_TRANSACTION_NAMING', true );     // Rich transaction names
define( 'WP_OTEL_ENABLE_ERROR_TRACKING', true );         // PHP errors and exceptions
define( 'WP_OTEL_ENABLE_LOW_LEVEL_INSTRUMENTATION', true ); // File I/O, DB, HTTP

// Optional features (disabled by default)
define( 'WP_OTEL_ENABLE_HOOK_TRACING', false );         // Spans for slow WordPress hooks
define( 'WP_OTEL_ENABLE_TEMPLATE_TRACKING', false );    // Theme template loading
define( 'WP_OTEL_ENABLE_CONTENT_CONTEXT', false );      // Post types, taxonomies
define( 'WP_OTEL_ENABLE_USER_CONTEXT', false );         // User roles (may contain PII)
define( 'WP_OTEL_ENABLE_LOG_EXPORT', false );           // Export logs to OTLP
define( 'WP_OTEL_CAPTURE_BACKTRACES', false );          // Include stack traces
define( 'WP_OTEL_EXPOSE_TRACE_CONTEXT_JS', false );     // Expose traceparent to JavaScript
```

### Performance Thresholds

Operations slower than these thresholds will create child spans (values in milliseconds):

```php
define( 'WP_OTEL_SLOW_QUERY_THRESHOLD', 200 );         // Database queries
define( 'WP_OTEL_SLOW_IO_THRESHOLD', 100 );            // File read/write
define( 'WP_OTEL_SLOW_HTTP_THRESHOLD', 1000 );         // Remote requests
define( 'WP_OTEL_SLOW_DIR_THRESHOLD', 200 );           // Directory operations
define( 'WP_OTEL_SLOW_SERIALIZATION_THRESHOLD', 200 ); // Serialize/unserialize
define( 'WP_OTEL_SLOW_HOOK_THRESHOLD', 100 );          // WordPress hooks
```

### Hook Tracing Configuration

Hook tracing is disabled by default, because it times every callback of the hooks it watches on each request. Enable it with `WP_OTEL_ENABLE_HOOK_TRACING`; the settings below only apply when it is on.

```php
// Create spans for slow WordPress hooks
define( 'WP_OTEL_ENABLE_HOOK_TRACING', true );

// Automatically trace ANY hook exceeding threshold (suppresses deprecation warnings)
define( 'WP_OTEL_TRACE_ALL_SLOW_HOOKS', true );

// Maximum number of hook spans per request (prevents span explosion)
define( 'WP_OTEL_MAX_HOOK_SPANS', 20 );
```

### Admin Bar Integration

```php
// Enable trace indicator in WordPress admin bar
define( 'WP_OTEL_SHOW_ADMIN_BAR_INDICATOR', true );

// Configure trace URL pattern for clickable links
define( 'WP_OTEL_TRACE_URL_PATTERN', 'https://signoz.example.com/trace/{trace_id}' );
```

## Debug Cookie Mode

Debug mode allows administrators to temporarily override configuration for testing without affecting production:

1. Navigate to **Settings > OtelPress Agent > Configurator**
2. Configure your desired settings
3. Click **Save Debug-Cookie Configuration**
4. Go to **Status & Setup** tab and click **Enable Debug Mode**

The debug cookie:
- Lasts 24 hours
- Is signed with your site's `AUTH_KEY` and `AUTH_SALT`, so it only works on the site that issued it
- Can be quickly toggled on/off via the admin bar
- Automatically updates when you save new configuration

**Use Cases:**
- Test different tracing configurations without modifying wp-config.php
- Enable deeper instrumentation for debugging specific issues
- Debug production problems without performance impact on other users

## Admin Bar Indicator

When enabled, the admin bar shows:
- **Blue Icon**: Normal operation
- **Yellow Icon**: Debug mode active
- **Red Icon**: Slow operations detected

Click the indicator to see:
- Current Trace ID (clickable if trace URL configured)
- Span ID
- Service name and environment
- Preliminary performance stats (DB queries, hooks, HTTP requests, etc.)
- Debug mode toggle

## Test Suite

Built-in test suite to verify instrumentation:

1. Navigate to **Settings > OtelPress Agent > Tests**
2. Run individual tests or all tests
3. Each test generates a trace with a unique Trace ID
4. Copy the Trace ID to find the trace in your collector

**Note:** Test suite is disabled when debug cookie is active (AJAX requests don't include cookies).

## Distributed Tracing

OtelPress Agent supports W3C Trace Context for distributed tracing across your infrastructure:

### Nginx Configuration

Inject trace headers at the reverse proxy level:

```nginx
location / {
    proxy_set_header traceparent "00-$trace_id-$span_id-01";
    proxy_pass http://wordpress;
}
```

### AJAX Correlation

Enable trace context exposure to correlate AJAX requests:

```php
define( 'WP_OTEL_EXPOSE_TRACE_CONTEXT_JS', true );
```

Then in your JavaScript:

```javascript
jQuery.ajaxSetup({
    headers: {
        'traceparent': window.WP_OTEL_TRACE_CONTEXT
    }
});
```

## Attribute Prefix

All custom span attributes use a configurable prefix (default: `opa.`):

```php
define( 'WP_OTEL_ATTRIBUTE_PREFIX', 'opa.' );
```

This creates attributes like:
- `opa.db.total_count`
- `opa.hook.name`
- `opa.enduser.id`
- `opa.error.message`

## Performance Impact

OtelPress Agent is designed for production use with minimal overhead:

- **Root span creation**: ~0.5ms
- **Per-operation tracking**: ~0.1ms
- **Background export**: Non-blocking via `fastcgi_finish_request()`
- **Threshold-based spans**: Only creates spans for slow operations
- **Batch processing**: Spans exported in batches to reduce network calls

**Recommended for production:**
- Keep thresholds reasonable (100-200ms minimum)
- Limit `WP_OTEL_MAX_HOOK_SPANS` to prevent span explosion
- Disable `WP_OTEL_CAPTURE_BACKTRACES` unless debugging
- Use `WP_OTEL_TRACE_ALL_SLOW_HOOKS` carefully (suppresses deprecation warnings)

## Troubleshooting

### No traces appearing in collector

1. **Check OTLP connection**: Visit **Settings > OtelPress Agent > Status & Setup** and click **Retest**
2. **Verify endpoint**: Ensure `WP_OTEL_ENDPOINT` is correct and reachable
3. **Check collector logs**: Look for connection errors or authentication issues
4. **Test manually**: `curl http://localhost:4318/v1/traces` should return 405 (Method Not Allowed)

### PHP extension not loading

1. **Verify installation**: `php -m | grep opentelemetry`
2. **Check php.ini**: Ensure `extension=opentelemetry.so` is present
3. **Restart PHP**: `sudo systemctl restart php8.2-fpm` (adjust version as needed)
4. **Check module path**: `php -i | grep extension_dir`

### Slow performance

1. **Increase thresholds**: Raise threshold values to reduce span creation
2. **Disable backtraces**: Set `WP_OTEL_CAPTURE_BACKTRACES` to false
3. **Limit hook spans**: Reduce `WP_OTEL_MAX_HOOK_SPANS`
4. **Check collector**: Ensure your OTLP endpoint is responding quickly

### Debug mode not working

1. **Check AUTH_KEY and AUTH_SALT**: Ensure both are defined in wp-config.php, before the line that loads `bootstrap.php`
2. **Clear cookies**: Delete `otel_debug_cookie` and try again
3. **Save configuration first**: Debug mode requires saved configuration in Configurator tab
4. **Check browser console**: Look for "OtelPress: Debug cookie" messages

## Support Level

**Active:** 10up is actively working on this, and we expect to continue work for the foreseeable future including keeping tested up to the most recent version of WordPress. Bug reports, feature requests, questions, and pull requests are welcome.

## Changelog

A complete listing of all notable changes to OtelPress Agent are documented in [CHANGELOG.md](https://github.com/10up/otelpress-agent/blob/develop/CHANGELOG.md).

## Contributing

Please read [CODE_OF_CONDUCT.md](https://github.com/10up/otelpress-agent/blob/develop/CODE_OF_CONDUCT.md) for details on our code of conduct, [CONTRIBUTING.md](https://github.com/10up/otelpress-agent/blob/develop/CONTRIBUTING.md) for details on the process for submitting pull requests to us, and [CREDITS.md](https://github.com/10up/otelpress-agent/blob/develop/CREDITS.md) for a listing of maintainers of, contributors to, and libraries used by OtelPress Agent.

## Like what you see?

[![Work with the 10up WordPress Practice at Fueled](https://github.com/10up/.github/blob/trunk/profile/10up-github-banner.jpg)](http://10up.com/contact/)
