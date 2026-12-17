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

## Workflow

The `develop` branch is the development branch, which means it contains the next version to be released. `trunk` contains the latest released version. Always work on the `develop` branch and open pull requests against `develop`. Every pull request and issue goes in the milestone of the version it ships in.

Neither branch contains the bundled dependencies (`vendor-prefixed/`). They only exist in the version tags, which the [Build and Tag](https://github.com/10up/otelpress-agent/actions/workflows/build-and-tag.yml) action creates when `trunk` receives a push.

## Release instructions

Open a [new blank issue](https://github.com/10up/otelpress-agent/issues/new) with `[Release] X.Y.Z`, then copy and paste the following items, replacing version numbers and links to the milestone.

- [ ] 1. Branch: Starting from `develop`, cut a release branch named `release/X.Y.Z` for your changes.
- [ ] 2. Version bump: Bump the version number in `otelpress-agent.php` (both the plugin "Version:" property and the `OPA_VERSION` constant), `otelpress-agent-loader.php` (the "Version:" property), `includes/classes/Bootstrap.php` (the `OPA_VERSION` constant), and the download commands in the "Installation" section of `README.md`, if they do not already reflect the version being released. Run `composer check-versions`: it fails if the version strings differ, and prints the version otherwise.
- [ ] 3. Changelog: Add/update the changelog in `CHANGELOG.md`, ensuring to link the [X.Y.Z] release reference in the footer of `CHANGELOG.md` (e.g., https://github.com/10up/otelpress-agent/compare/X.Y.Z-1...X.Y.Z).
- [ ] 4. Props: Update `CREDITS.md` file with any new contributors, confirm maintainers are accurate.
- [ ] 5. Readme updates: Make any other changes to `README.md` as necessary.
- [ ] 6. Security policy: Update the "Supported Versions" table in `SECURITY.md`, and add any advisory published with this release to its "Known Vulnerabilities" table.
- [ ] 7. New files: Check to be sure any new files/paths that are unnecessary in the production version are included in `.gitattributes`.
- [ ] 8. Release date: Double check the release date in `CHANGELOG.md`.
- [ ] 9. Merge: Merge the release branch/PR into `develop`, then make a non-fast-forward merge from `develop` into `trunk` (`git checkout trunk && git merge --no-ff develop`). `trunk` contains the stable development version.
- [ ] 10. Test: While still on the `trunk` branch, test for functionality locally: run `composer install --no-dev`, `composer test:smoke`, and the end-to-end tests.
- [ ] 11. Push: Push your `trunk` branch to GitHub (e.g. `git push origin trunk`).
- [ ] 12. [Check the _Build and Tag_ action](https://github.com/10up/otelpress-agent/actions/workflows/build-and-tag.yml): a new tag named with the version number should've been created. It should contain the `vendor-prefixed` directory.
- [ ] 13. Release: Create a [new release](https://github.com/10up/otelpress-agent/releases/new):
   * **Tag**: The tag created in the previous step
   * **Release title**: `Version X.Y.Z`
   * **Description**: Release changelog from `CHANGELOG.md` + `See: https://github.com/10up/otelpress-agent/milestone/#?closed=1`
- [ ] 14. [Check the _Release Zip_ action](https://github.com/10up/otelpress-agent/actions/workflows/release-zip.yml): the release should have an `otelpress-agent.zip` file attached. Run the commands of the "Installation" section of `README.md` on a test site to confirm that they work with it.
- [ ] 15. Close milestone: Edit the [milestone](https://github.com/10up/otelpress-agent/milestone/#) with release date (in the `Due date (optional)` field) and link to GitHub release (in the `Description` field), then close the milestone.
- [ ] 16. Punt incomplete items: If any open issues or PRs which were milestoned for `X.Y.Z` do not make it into the release, update their milestone to `X.Y.Z+1`, `X.Y+1.0`, `X+1.0.0` or `Future Release`.

## Hotfix release instructions

There may be cases where we have an urgent/important fix that ideally gets into a release quickly without any other changes (e.g., a "hotfix"), so as to reduce (1) the amount of testing needed before being confident in the release and (2) the chance of unintended side effects from the other changes already merged into `develop`. In those cases, the normal release instructions above will not suffice, as they would release everything merged into `develop`. The following are the recommended steps to take.

1. Branch: Starting from `trunk`, cut a hotfix release branch named `hotfix/X.Y.Z` for your hotfix change(s).
1. Follow items 2 to 8 of the release instructions above (version bump, changelog, props, readme updates, security policy, new files, and release date).
1. Merge: Merge the hotfix branch/PR into `trunk`.
1. Follow items 10 to 16 of the release instructions above (test, push, check the actions, release, close the milestone, and punt incomplete items).
1. Merge `trunk` back into `develop`, so the next release contains the hotfix.

## Questions?

- **Documentation**: See [README.md](README.md)
- **Code of Conduct**: See [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md)
- **10up Engineering Best Practices**: https://10up.github.io/Engineering-Best-Practices/

## License

By contributing to OtelPress Agent, you agree that your contributions will be licensed under the GPL v2 or later.
