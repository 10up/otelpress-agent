# Working on OtelPress Agent as an agent

This file is for coding agents. People should start with [README.md](README.md) and [CONTRIBUTING.md](CONTRIBUTING.md); everything there applies to agents too, and this file only adds what is not written there.

## What this is

A WordPress must-use plugin that sends traces and logs to an OTLP collector with the OpenTelemetry PHP SDK. It loads in two steps: `bootstrap.php` is required from `wp-config.php` before WordPress loads, and `otelpress-agent-loader.php` is symlinked into `mu-plugins`. PHP 8.2 to 8.5 are supported, with and without the OpenTelemetry PHP extension, and without warnings or deprecation notices on any of them.

## Rules

- Branch from `develop` and open pull requests against it. `trunk` only receives releases.
- Put every pull request and issue in the milestone of the version it ships in.
- Commit subjects follow conventional commits, in lowercase (`fix:`, `chore:`, `docs:`, `test:`, `refactor:`). Write US English with the serial comma.
- Version bumps, `CHANGELOG.md`, and `CREDITS.md` only change in a release branch, never in a feature pull request. The steps are in the `release` skill (`.agents/skills/release/SKILL.md`).
- Never commit `vendor/` or `vendor-prefixed/`. The release workflow adds `vendor-prefixed/` to the version tags.
- Ask the person you work for before you commit, push, open or merge a pull request, open or close an issue, or publish a release.
- Never write a secret (API key, password, or kubeconfig content) to a file in this repository, a commit, an issue, or a pull request, and do not print one in your output.
- Security problems are not described in public issues, pull requests, commit messages, or the changelog before a fix is released. See [SECURITY.md](SECURITY.md).

## Commands

```bash
composer install            # Installs dependencies and prefixes them into vendor-prefixed/ (Strauss).
composer lint               # PHPCS with the 10up-Default ruleset. composer lint-fix applies the automatic fixes.
composer test:smoke         # Boots the agent and exports to a fake collector; any PHP warning or notice fails it.
composer test:dependencies  # Fails if a bundled dependency has a known advisory.
composer check-versions     # Fails if the version strings differ; prints the version otherwise.
```

The dependencies are prefixed with `OPA\VendorPrefixed`. Code in `includes/` must reference the prefixed classes, and a dependency change needs `composer install` again before testing.

## End-to-end tests

These need Docker and Node.js (see `.nvmrc`), and nothing else: the collector is a local container that writes what it receives to a file. Always use the npm scripts.

```bash
npm ci && npx playwright install chromium
npm run env:start        # WordPress at http://localhost:8889 (admin / password) and the collector.
npm run playwright:test
npm run env:stop
```

- The OpenTelemetry PHP extension changes which spans exist, so run both modes when you touch instrumentation: `OPA_E2E_EXTENSION=1 npm run e2e:setup && OPA_E2E_EXTENSION=1 npm run playwright:test`, then `npm run e2e:setup` to remove the extension again.
- To use another PHP version, create `.wp-env.override.json` with `{ "phpVersion": "8.5" }`, then run `npx wp-env start --update && npm run e2e:setup`.
- The last step of a run fails if `wp-content/debug.log` has an entry the tests did not cause on purpose. Treat that as a real failure.
- Restart the environment after you switch to a branch without `tests/e2e` and back.
- Other gotchas are in the "End-to-End Tests" section of CONTRIBUTING.md.

## Testing against a real backend (optional)

The end-to-end tests are enough for most changes. Checking how traces and logs look in a real backend (SigNoz, for example) needs access that is not in this repository. Ask the person you work for; do not look for credentials yourself. You need:

1. **A WordPress site with the plugin installed** as the README describes, with `WP_OTEL_ENDPOINT` set to a collector the site can reach, and service names that identify the test (`WP_OTEL_SERVICE_NAME`, `WP_OTEL_CRON_SERVICE_NAME`), so its data is easy to find and to tell apart from real sites.
2. **A route to the collector.** When the collector runs in a Kubernetes cluster, that is a port-forward such as:

   ```bash
   KUBECONFIG=<kubeconfig file> kubectl -n <namespace> port-forward --address <address> svc/<collector service> 4318:4318
   ```

   A site in a Docker container reaches the host as `host.docker.internal`, so `<address>` must be the Docker bridge address (usually `172.17.0.1`), not the default `127.0.0.1`. The endpoint is then `http://host.docker.internal:4318`.
3. **A backend API key to read the data back**, in an environment variable or an `.env` file outside this repository. For SigNoz, send it as the `SIGNOZ-API-KEY` header. `POST /api/v1/services` lists the services, and `POST /api/v5/query_range` queries traces and logs.

If the collector is a shared or production one:

- Keep the options that record personal data (`WP_OTEL_ENABLE_USER_CONTEXT`, for example) off unless the test is about them.
- Stop the port-forward when the test is done. Only stop processes you started.
- Do not send load tests through it.
