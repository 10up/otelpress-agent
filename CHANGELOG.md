# Changelog

All notable changes to this project will be documented in this file, per [the Keep a Changelog standard](http://keepachangelog.com/).

## [Unreleased]

<!--
### Added
### Changed
### Deprecated
### Removed
### Fixed
### Security
### Developer
-->

## [1.0.2] - 2026-12-XX

**Note that this release bumps the minimum required PHP version to 8.2.** It is also the first release with a ready-to-install `otelpress-agent.zip` file: see the new installation steps in the README.

### Added
* An `otelpress-agent.zip` file, with all dependencies included, is attached to every release, and the installation steps use it. Props [@felipeelia](https://github.com/felipeelia) via [#12](https://github.com/10up/otelpress-agent/pull/12) and [#13](https://github.com/10up/otelpress-agent/pull/13).

### Changed
* Bumped the minimum required PHP version to 8.2 and updated the OpenTelemetry and Symfony dependencies. PHP 8.2 to 8.5 are supported. Props [@felipeelia](https://github.com/felipeelia) via [#5](https://github.com/10up/otelpress-agent/pull/5).
* The debug cookie is created in a single place and its signature is validated before it is used. Props [@felipeelia](https://github.com/felipeelia) via [#11](https://github.com/10up/otelpress-agent/pull/11).
* Hook tracing is documented as disabled by default, which is how it already worked, and the Configurator only adds it to the generated snippet when it is enabled. Props [@felipeelia](https://github.com/felipeelia) via [#20](https://github.com/10up/otelpress-agent/pull/20).

### Fixed
* `stream_wrapper_register()` warning on every request, caused by the prefix of the bundled dependencies. Props [@felipeelia](https://github.com/felipeelia) and [@zietbukuel](https://github.com/zietbukuel) via [#6](https://github.com/10up/otelpress-agent/pull/6).
* Deprecation notice for the `E_STRICT` constant on PHP 8.4 and later. Props [@felipeelia](https://github.com/felipeelia) via [#7](https://github.com/10up/otelpress-agent/pull/7).
* A slow callback that was the only one on its hook was reported twice. Props [@felipeelia](https://github.com/felipeelia) via [#19](https://github.com/10up/otelpress-agent/pull/19).
* The built-in "Slow Hook Execution" test did not produce a hook span. Props [@felipeelia](https://github.com/felipeelia) via [#20](https://github.com/10up/otelpress-agent/pull/20).
* The instrumentation scope version of exported spans and logs was always `1.0.0`, instead of the plugin version. Props [@felipeelia](https://github.com/felipeelia) via [#23](https://github.com/10up/otelpress-agent/pull/23).
* Deprecation notices and an empty statement in the span of slow queries that have a long quoted value. Props [@felipeelia](https://github.com/felipeelia) via [#25](https://github.com/10up/otelpress-agent/pull/25).

### Security
* Updated the bundled telemetry dependencies that had security advisories. Props [@rickalee](https://github.com/rickalee) via [#4](https://github.com/10up/otelpress-agent/pull/4).

### Developer
* Smoke and dependency tests on PHP 8.2 to 8.5, and fixes to the command-line tooling. Props [@felipeelia](https://github.com/felipeelia) via [#8](https://github.com/10up/otelpress-agent/pull/8).
* Linting with the `10up-Default` ruleset. Props [@felipeelia](https://github.com/felipeelia) via [#9](https://github.com/10up/otelpress-agent/pull/9) and [#10](https://github.com/10up/otelpress-agent/pull/10).
* Workflows that build, tag, and package a release. Props [@felipeelia](https://github.com/felipeelia) via [#12](https://github.com/10up/otelpress-agent/pull/12) and [#13](https://github.com/10up/otelpress-agent/pull/13).
* End-to-end tests with Playwright, `wp-env`, and a real OpenTelemetry Collector, with and without the OpenTelemetry PHP extension. Props [@felipeelia](https://github.com/felipeelia) via [#16](https://github.com/10up/otelpress-agent/pull/16) and [#18](https://github.com/10up/otelpress-agent/pull/18).
* Release and hotfix instructions, a security policy, and instructions for coding agents. Props [@felipeelia](https://github.com/felipeelia) via [#21](https://github.com/10up/otelpress-agent/pull/21).

## [1.0.1] - 2025-11-26

### Changed
* The bundled dependencies are prefixed with Strauss, so they do not conflict with other copies on the same site. Props [@felipeelia](https://github.com/felipeelia) via [#1](https://github.com/10up/otelpress-agent/pull/1).

## [1.0.0] - 2025-11-24

### Added
* Initial version of the plugin. Props [@tott](https://github.com/tott).

[Unreleased]: https://github.com/10up/otelpress-agent/compare/trunk...develop
[1.0.2]: https://github.com/10up/otelpress-agent/compare/1.0.1...1.0.2
[1.0.1]: https://github.com/10up/otelpress-agent/compare/1.0.0...1.0.1
[1.0.0]: https://github.com/10up/otelpress-agent/releases/tag/1.0.0
