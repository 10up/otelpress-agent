import { test, expect, type Page } from '@playwright/test';
import {
	ADMIN_STORAGE_STATE,
	EXTENSION_ENABLED,
	SERVICE_NAME,
	SETTINGS_URL,
	readSpans,
	spansOfTrace,
	uniqueMarker,
	waitFor,
	waitForRequestSpan,
} from './utils';

test.use({ storageState: ADMIN_STORAGE_STATE });

/** Runs one of the built-in tests and returns the trace ID the screen reports for it. */
const runBuiltInTest = async (page: Page, name: string): Promise<string> => {
	await page.goto(`${SETTINGS_URL}&tab=tests`);
	await page.locator(`.opa-test-card[data-test="${name}"]`).click();

	const traceId = page.locator('.opa-test-results .opa-trace-id code');
	await expect(traceId).toHaveText(/^[0-9a-f]{32}$/);
	return (await traceId.textContent()) as string;
};

const waitForExceptionEvents = (traceId: string, minimum: number) =>
	waitFor(`${minimum} exception event(s) in trace ${traceId}`, () => {
		const events = spansOfTrace(traceId).flatMap((span) =>
			span.events.filter((event) => event.name === 'exception'),
		);
		return events.length >= minimum ? events : undefined;
	});

test.describe('Settings screen', () => {
	test('The status tab reports a working installation', async ({ page }) => {
		await page.goto(`${SETTINGS_URL}&tab=status`);

		await expect(page.locator('.opa-status-badge')).toContainText('ACTIVE');

		const checks = page.locator('.opa-check-item');
		await expect(checks.filter({ hasText: 'Bootstrap Loaded Early' })).toContainText(
			'Bootstrap loaded from wp-config.php',
		);
		await expect(checks.filter({ hasText: 'OpenTelemetry Initialized' })).toContainText(
			'OpenTelemetry SDK is active',
		);
		await expect(checks.filter({ hasText: 'OTLP Endpoint Connection' })).toContainText(
			'Connected to',
		);
		await expect(checks.filter({ hasText: 'Composer Dependencies' })).toContainText(
			'Composer dependencies are installed',
		);
	});

	test('The status tab reports whether the PHP extension is loaded', async ({ page }) => {
		await page.goto(`${SETTINGS_URL}&tab=status`);

		// This also confirms the tests site matches the mode the tests were started in.
		const check = page.locator('.opa-check-item').filter({ hasText: 'PHP Extension Loaded' });
		if (EXTENSION_ENABLED) {
			await expect(check).not.toContainText('Extension not loaded');
		} else {
			await expect(check).toContainText('Extension not loaded');
		}
	});

	for (const [tab, heading] of [
		['config', 'Current Configuration'],
		['configurator', 'Configurator'],
		['tests', 'Test Suite'],
		['docs', 'Documentation'],
	]) {
		test(`The ${tab} tab loads without JavaScript errors`, async ({ page }) => {
			const errors: string[] = [];
			page.on('pageerror', (error) => errors.push(error.message));

			await page.goto(`${SETTINGS_URL}&tab=${tab}`);

			await expect(page.locator('.nav-tab-active')).toContainText(heading);
			await expect(page.locator('.wrap')).not.toContainText(/Fatal error|Warning:|Deprecated:/);
			expect(errors).toEqual([]);
		});
	}

	test('The current configuration tab shows the values from wp-config.php', async ({ page }) => {
		await page.goto(`${SETTINGS_URL}&tab=config`);

		const table = page.locator('.wrap');
		await expect(table).toContainText(SERVICE_NAME);
		await expect(table).toContainText('http://host.docker.internal:4328');
	});
});

test.describe('Configurator', () => {
	test('The wp-config.php snippet only includes hook tracing when it is turned on', async ({ page }) => {
		await page.goto(`${SETTINGS_URL}&tab=configurator`);

		const hookTracing = page.locator('input[name="opa_feature_hook_tracing"]');
		const snippet = page.locator('#opa-snippet-code');

		// Hook tracing is off by default, so turning it on has to be part of the snippet.
		await hookTracing.check();
		await page.locator('.opa-generate-snippet').first().click();
		await expect(snippet).toContainText("define( 'WP_OTEL_ENABLE_HOOK_TRACING', true );");
		await page.locator('.opa-snippet-modal-close').click();

		await hookTracing.uncheck();
		await page.locator('.opa-generate-snippet').first().click();
		await expect(snippet).toBeVisible();
		await expect(snippet).not.toContainText('WP_OTEL_ENABLE_HOOK_TRACING');
	});
});

test.describe('Admin bar', () => {
	test('The indicator shows the trace of the page, and that trace reaches the collector', async ({
		page,
	}) => {
		await page.goto(`${SETTINGS_URL}&tab=status`);

		const traceLink = page.locator('#wp-admin-bar-opa-trace-id a');
		const traceId = ((await traceLink.textContent()) || '').replace('Trace ID:', '').trim();
		expect(traceId).toMatch(/^[0-9a-f]{32}$/);
		await expect(traceLink).toHaveAttribute('href', `http://localhost:8889/trace/${traceId}`);
		await expect(page.locator('#wp-admin-bar-opa-service-name')).toContainText(SERVICE_NAME);
		await expect(page.locator('#wp-admin-bar-opa-environment')).toContainText('e2e');

		const span = await waitFor(`the root span of trace ${traceId}`, () =>
			spansOfTrace(traceId).find((item) => item.parentSpanId === ''),
		);
		expect(String(span.attributes['http.target'])).toContain('page=otelpress-agent');
		expect(span.resource['service.name']).toBe(SERVICE_NAME);
	});
});

test.describe('Built-in test suite', () => {
	test('The warning test sends a trace with the warning', async ({ page }) => {
		const traceId = await runBuiltInTest(page, 'warning');

		const events = await waitForExceptionEvents(traceId, 1);
		expect(String(events[0].attributes['exception.message'])).toContain('nonexistent_key');
		expect(String(events[0].attributes['code.filepath'])).toContain('TestSuite.php');
	});

	test('The notice test sends a trace with the error', async ({ page }) => {
		const traceId = await runBuiltInTest(page, 'notice');

		const events = await waitForExceptionEvents(traceId, 1);
		expect(String(events[0].attributes['code.filepath'])).toContain('TestSuite.php');
	});

	test('The multiple errors test sends every error in one trace', async ({ page }) => {
		const traceId = await runBuiltInTest(page, 'multiple_errors');

		const events = await waitForExceptionEvents(traceId, 2);
		expect(events.length).toBeGreaterThanOrEqual(2);
	});

	test('The slow hook test sends a hook span', async ({ page }) => {
		const traceId = await runBuiltInTest(page, 'slow_hook');

		const hookSpan = await waitFor(`a hook span in trace ${traceId}`, () =>
			spansOfTrace(traceId).find((span) => span.name === 'hook.opa_test_slow_hook'),
		);
		expect(spansOfTrace(traceId).filter((span) => span.name === 'hook.opa_test_slow_hook')).toHaveLength(1);
		expect(Number(hookSpan.attributes['opa.hook.duration_ms'])).toBeGreaterThanOrEqual(100);
	});

	test('The slow query test sends its trace', async ({ page }) => {
		const traceId = await runBuiltInTest(page, 'slow_query');

		const span = await waitFor(`the root span of trace ${traceId}`, () =>
			spansOfTrace(traceId).find((item) => item.parentSpanId === ''),
		);
		expect(String(span.attributes['http.target'])).toContain('admin-ajax.php');

		// The query span itself needs the PHP extension.
		if (EXTENSION_ENABLED) {
			const querySpan = await waitFor(`a query span in trace ${traceId}`, () =>
				spansOfTrace(traceId).find((item) => item.name === 'mysqli_query'),
			);
			expect(String(querySpan.attributes['opa.db.statement'])).toContain('SLEEP');
		}
	});
});

test.describe('Debug mode', () => {
	const DEBUG_SERVICE_NAME = 'otelpress-e2e-debug';

	test('Debug mode overrides the configuration for the browser that enabled it, and only that one', async ({
		page,
		playwright,
	}) => {
		// Save a debug configuration with a different service name.
		await page.goto(`${SETTINGS_URL}&tab=configurator`);
		await page.locator('input[name="opa_service_name"]').fill(DEBUG_SERVICE_NAME);
		await page.getByRole('button', { name: 'Save Debug-Cookie Configuration' }).first().click();
		await expect(page.locator('.notice-success, .updated').first()).toContainText('Settings saved');

		// Enable debug mode.
		await page.goto(`${SETTINGS_URL}&tab=status`);
		await page.locator('#opa-enable-debug-mode').click();
		await expect(page.locator('#opa-disable-debug-mode')).toBeVisible();

		const cookie = (await page.context().cookies()).find((item) => item.name === 'otel_debug_cookie');
		expect(cookie).toBeDefined();
		expect(cookie?.value.split('.')).toHaveLength(2);

		// A request from this browser is reported under the debug service name.
		const withCookie = uniqueMarker();
		await page.request.get(`/?marker=${withCookie}`);
		expect((await waitForRequestSpan(withCookie)).resource['service.name']).toBe(DEBUG_SERVICE_NAME);

		// A request from anyone else is not affected.
		const anonymous = await playwright.request.newContext({ baseURL: 'http://localhost:8889' });
		const withoutCookie = uniqueMarker();
		await anonymous.get(`/?marker=${withoutCookie}`);
		expect((await waitForRequestSpan(withoutCookie)).resource['service.name']).toBe(SERVICE_NAME);

		// A cookie whose content was changed after it was issued is ignored.
		const [payload, signature] = (cookie?.value as string).split('.');
		const changed = Buffer.from(
			Buffer.from(payload, 'base64url')
				.toString('utf8')
				.replace(DEBUG_SERVICE_NAME, 'otelpress-e2e-other'),
		).toString('base64url');
		expect(changed).not.toBe(payload);
		const changedMarker = uniqueMarker();
		await anonymous.get(`/?marker=${changedMarker}`, {
			headers: { Cookie: `otel_debug_cookie=${changed}.${signature}` },
		});
		expect((await waitForRequestSpan(changedMarker)).resource['service.name']).toBe(SERVICE_NAME);
		await anonymous.dispose();

		// Disable debug mode: the browser goes back to the regular configuration.
		await page.goto(`${SETTINGS_URL}&tab=status`);
		await page.locator('#opa-disable-debug-mode').click();
		await expect(page.locator('#opa-enable-debug-mode')).toBeVisible();

		const afterDisable = uniqueMarker();
		await page.request.get(`/?marker=${afterDisable}`);
		expect((await waitForRequestSpan(afterDisable)).resource['service.name']).toBe(SERVICE_NAME);
	});
});
