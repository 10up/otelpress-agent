import { defineConfig, devices } from '@playwright/test';

/**
 * See https://playwright.dev/docs/test-configuration.
 */
export default defineConfig({
	testDir: './specs',
	outputDir: './test-results',
	/* The tests share one WordPress site and one collector output file. */
	fullyParallel: false,
	workers: 1,
	forbidOnly: !!process.env.CI,
	retries: process.env.CI ? 1 : 0,
	reporter: [['list'], ['html', { outputFolder: './playwright-report', open: 'never' }]],
	use: {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
		trace: process.env.CI ? 'on-first-retry' : 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
	projects: [
		{
			// Logs in once and empties the debug log; the "debug log" project runs when everything else is done.
			name: 'setup',
			testMatch: /global\.setup\.ts/,
			teardown: 'debug log',
		},
		{
			name: 'chromium',
			testMatch: /.*\.spec\.ts/,
			use: { ...devices['Desktop Chrome'] },
			dependencies: ['setup'],
		},
		{
			name: 'debug log',
			testMatch: /debug-log\.teardown\.ts/,
		},
	],
});
