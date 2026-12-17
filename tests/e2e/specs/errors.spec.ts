import { test, expect } from '@playwright/test';
import { STATUS, uniqueMarker, waitForRequestSpan } from './utils';

test.describe('Error tracking', () => {
	test('A PHP warning is recorded as an event on the request span', async ({ request }) => {
		const marker = uniqueMarker();
		const response = await request.get(`/?opa_e2e=warning&marker=${marker}`);
		expect(response.status()).toBe(200);

		const span = await waitForRequestSpan(marker);
		const event = span.events.find((item) => item.name === 'exception');

		expect(event).toBeDefined();
		expect(event?.attributes['exception.type']).toBe('E_USER_WARNING');
		expect(event?.attributes['exception.message']).toBe(`E2E warning ${marker}`);
		expect(String(event?.attributes['code.filepath'])).toContain('opa-e2e-helpers.php');
		expect(Number(event?.attributes['code.lineno'])).toBeGreaterThan(0);
		// A warning does not fail the request.
		expect(span.statusCode).toBe(STATUS.OK);
	});

	test('An uncaught exception marks the span as an error', async ({ request }) => {
		const marker = uniqueMarker();
		const response = await request.get(`/?opa_e2e=exception&marker=${marker}`);
		expect(response.status()).toBe(500);

		const span = await waitForRequestSpan(marker);
		const event = span.events.find((item) => item.name === 'exception');

		expect(span.statusCode).toBe(STATUS.ERROR);
		expect(Number(span.attributes['http.status_code'])).toBe(500);
		expect(event?.attributes['exception.type']).toBe('RuntimeException');
		expect(event?.attributes['exception.message']).toBe(`E2E exception ${marker}`);
		expect(String(event?.attributes['exception.stacktrace'])).toContain('opa-e2e-helpers.php');
	});

	test('A request without errors has no exception events', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?marker=${marker}`);

		const span = await waitForRequestSpan(marker);
		expect(span.events.filter((item) => item.name === 'exception')).toHaveLength(0);
	});
});
