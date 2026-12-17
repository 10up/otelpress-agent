import { test, expect } from '@playwright/test';
import { SERVICE_NAME, readLogs, uniqueMarker, waitFor, waitForRequestSpan } from './utils';

test.describe('Helper functions', () => {
	test('Attributes added by a plugin end up on the request span', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=api&marker=${marker}`);

		const span = await waitForRequestSpan(marker);
		expect(span.attributes['e2e.single']).toBe(marker);
		expect(span.attributes['e2e.first']).toBe('one');
		expect(Number(span.attributes['e2e.second'])).toBe(2);
	});

	test('An error recorded by a plugin ends up on the request span', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=record_error&marker=${marker}`);

		const span = await waitForRequestSpan(marker);
		expect(span.attributes['error.message']).toBe(`E2E recorded error ${marker}`);
	});

	test('Log records are exported and linked to the trace of their request', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=api&marker=${marker}`);

		const span = await waitForRequestSpan(marker);
		const info = await waitFor(`the info log for ${marker}`, () =>
			readLogs().find((record) => record.body === `E2E info log ${marker}`),
		);
		const error = await waitFor(`the error log for ${marker}`, () =>
			readLogs().find((record) => record.body === `E2E error log ${marker}`),
		);

		expect(info.resource['service.name']).toBe(SERVICE_NAME);
		expect(info.traceId).toBe(span.traceId);
		expect(info.spanId).toBe(span.spanId);
		expect(info.attributes['e2e.context']).toBe('from-helper');
		// OpenTelemetry severity numbers: 9 is INFO, 17 is ERROR.
		expect(info.severityNumber).toBe(9);
		expect(error.severityNumber).toBe(17);
		expect(error.traceId).toBe(span.traceId);
	});
});
