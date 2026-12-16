# Contributing to OtelPress Agent

Thank you for your interest in contributing to OtelPress Agent! This document provides guidelines for contributing to the project.

## Ways to Contribute

Contributing isn't just writing code - there are many ways to help:

### Reporting Bugs

If you find a bug, please [open an issue](https://github.com/10up/otelpress-agent/issues/new) with:
- Clear description of the problem
- Steps to reproduce
- Expected vs actual behavior
- Environment details (WordPress version, PHP version, collector type)
- Screenshots or trace IDs if relevant

### Suggesting Features

Feature requests are welcome! Please [open an issue](https://github.com/10up/otelpress-agent/issues/new) describing:
- The problem you're trying to solve
- Your proposed solution
- Why this would benefit other users
- Any implementation ideas

### Submitting Pull Requests

1. **Fork the repository** and create a branch from `develop`
2. **Make your changes** following our coding standards
3. **Test thoroughly** - use the built-in test suite and verify traces in a collector
4. **Update documentation** if you're changing functionality
5. **Submit a pull request** against the `develop` branch

## Development Setup

### Prerequisites

- WordPress 6.0+
- PHP 8.2+
- Composer
- OpenTelemetry PHP extension (optional but recommended)
- A running OTLP collector (SigNoz, Jaeger, etc.)

### Local Environment

1. **Clone the repository** into `wp-content/mu-plugins/`:
   ```bash
   cd wp-content/mu-plugins
   git clone https://github.com/10up/otelpress-agent.git
   cd otelpress-agent
   ```

2. **Install dependencies**:
   ```bash
   composer install
   ```

3. **Create loader symlink**:
   ```bash
   cd ..
   ln -s otelpress-agent/otelpress-agent-loader.php otelpress-agent-loader.php
   ```

4. **Configure wp-config.php** (see README.md for full instructions):
   ```php
   // Add before wp-settings.php
   if ( file_exists( __DIR__ . '/wp-content/mu-plugins/otelpress-agent/bootstrap.php' ) ) {
       require_once __DIR__ . '/wp-content/mu-plugins/otelpress-agent/bootstrap.php';
   }

   define( 'WP_OTEL_ENDPOINT', 'http://localhost:4318' );
   define( 'WP_OTEL_SERVICE_NAME', 'otelpress-dev' );
   ```

5. **Verify installation** at Settings > OtelPress Agent > Status & Setup

## Coding Standards

- Follow [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/)
- Use PHP 8.2+ features where appropriate
- Add PHPDoc blocks for all classes and methods
- Keep functions focused and single-purpose
- Use meaningful variable and function names

### Code Style

```bash
# Check coding standards
composer run lint

# Auto-fix issues
composer run lint-fix
```

## Testing

### End-to-End Tests

The end-to-end tests run a real WordPress site with the plugin installed as described in the README, and a real OpenTelemetry Collector that writes everything it receives to a file. [Playwright](https://playwright.dev/) makes the requests and then checks the traces and logs that reached the collector. No tracing backend is needed.

Requirements: Docker, Node.js (see `.nvmrc`), and a built plugin (`composer install`).

```bash
npm ci
npx playwright install chromium

# Start WordPress (http://localhost:8889, admin / password) and the collector.
npm run env:start

# Run the tests.
npm run playwright:test

# Stop everything.
npm run env:stop
```

To run the site on another PHP version, create a `.wp-env.override.json` file with, for example, `{ "phpVersion": "8.5" }`, and run `npx wp-env start --update && npm run e2e:setup`.

After switching to a branch that does not have the `tests/e2e` directory and back, restart the environment (`npm run env:stop && npm run env:start`): the plugin is mounted on a directory inside it.

Useful to know when writing tests:

- The collector's output is `tests/e2e/collector/output/telemetry.jsonl`, one OTLP export per line. `tests/e2e/specs/utils.ts` has helpers to read it.
- `tests/e2e/wordpress-files/mu-plugins/opa-e2e-helpers.php` triggers specific behavior (a warning, a slow hook, a log record) when a URL has `?opa_e2e=<scenario>`.
- The last step of every run fails if `wp-content/debug.log` has an entry the tests did not cause on purpose.
- The OpenTelemetry PHP extension is optional, so the suite runs in two modes. By default the tests site does not have it. To test the spans it provides (database queries, file reads, outgoing HTTP requests), set `OPA_E2E_EXTENSION=1` for both the setup and the run: `OPA_E2E_EXTENSION=1 npm run e2e:setup && OPA_E2E_EXTENSION=1 npm run playwright:test`. Run `npm run e2e:setup` without the variable to remove it again. CI runs both modes on every PHP version.
- `wp-env start` recreates the WordPress container when the configuration changes, which removes the extension; run the setup again afterwards.

### Built-in Test Suite

Use the admin interface test suite:
1. Navigate to Settings > OtelPress Agent > Tests
2. Run all tests
3. Verify traces appear in your collector
4. Check trace IDs match expected operations

### Manual Testing

When adding new features:
1. Test with debug cookie mode (temporary configuration)
2. Test with wp-config.php constants (permanent configuration)
3. Verify admin bar indicators update correctly
4. Check performance stats appear accurately
5. Test with and without PHP extension loaded

### Testing Checklist

- [ ] Code follows WordPress coding standards
- [ ] No PHP errors or warnings
- [ ] Traces appear correctly in collector
- [ ] Admin UI updates properly
- [ ] Debug mode works as expected
- [ ] Performance impact is minimal
- [ ] Documentation updated if needed

## Architecture Overview

Key components:

- **Bootstrap** (`includes/classes/Bootstrap.php`) - Initializes OpenTelemetry SDK
- **Config** (`includes/classes/Config.php`) - Manages all configuration
- **Plugin** (`otelpress-agent.php`) - Main plugin loader and service initialization
- **Services** (`includes/services/`) - Feature implementations (hooks, templates, errors, etc.)
- **Low-Level Instrumentation** (`includes/classes/LowLevelInstrumentation.php`) - PHP extension hooks
- **Admin** (`includes/admin/`) - Settings pages, configurator, test suite

## Pull Request Process

1. **Create an issue first** to discuss major changes
2. **Update the README** if you're adding/changing features
3. **Keep PRs focused** - one feature or fix per PR
4. **Write clear commit messages** following conventional commits:
   - `feat:` for new features
   - `fix:` for bug fixes
   - `docs:` for documentation
   - `refactor:` for code restructuring
   - `perf:` for performance improvements
5. **Reference issues** in your PR description (`Fixes #123`)
6. **Be responsive** to code review feedback

## Code Review Guidelines

All submissions require review. We look for:

- **Correctness** - Does it work as intended?
- **Performance** - Is it efficient for production use?
- **Security** - Are there any vulnerabilities?
- **Maintainability** - Is the code clear and well-documented?
- **Standards compliance** - Does it follow WordPress and PHP best practices?

## Release Process

Releases are managed by 10up maintainers:

1. Version bump in `otelpress-agent.php` and `composer.json`
2. Update `CHANGELOG.md` with release notes
3. Update `CREDITS.md` with contributors
4. Create release branch from `develop`
5. Merge to `trunk` after testing
6. Tag release with version number
7. Publish release notes on GitHub

## Questions?

- **Documentation**: See [README.md](README.md)
- **Code of Conduct**: See [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md)
- **10up Engineering Best Practices**: https://10up.github.io/Engineering-Best-Practices/

## License

By contributing to OtelPress Agent, you agree that your contributions will be licensed under the GPL v2 or later.
