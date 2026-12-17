import { test as teardown, expect } from '@playwright/test';
import { DEBUG_LOG, runInWordPress } from './utils';

/**
 * Entries the tests cause on purpose, or that the agent writes when WP_DEBUG is on.
 * Anything else in the debug log (a warning or a deprecation from the plugin's own
 * code, for example) fails the run.
 */
const EXPECTED = [
	// Scenarios in tests/e2e/wordpress-files/mu-plugins/opa-e2e-helpers.php.
	/opa-e2e-helpers\.php/,
	// The built-in tests in Settings > OtelPress Agent > Test Suite.
	/includes\/admin\/TestSuite\.php/,
	// The agent's own debug message when the OpenTelemetry PHP extension is not installed.
	/^OPA: Registering late low-level instrumentation hooks/,
];

teardown('The debug log only has the entries the tests cause on purpose', async () => {
	const log = runInWordPress('cat', DEBUG_LOG);

	// An entry starts with a timestamp and may span several lines (stack traces).
	const entries = log
		.split(/\n(?=\[\d{2}-\w{3}-\d{4} [\d:]+ UTC\] )/)
		.map((entry) => entry.replace(/^\[[^\]]+\] /, '').trim())
		.filter((entry) => entry !== '');

	const unexpected = entries.filter((entry) => !EXPECTED.some((pattern) => pattern.test(entry)));

	expect(unexpected, 'Unexpected entries in wp-content/debug.log').toEqual([]);
});
