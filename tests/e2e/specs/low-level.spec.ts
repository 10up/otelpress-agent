import { test, expect } from '@playwright/test';
import {
	EXTENSION_ENABLED,
	SPAN_KIND,
	spansOfTrace,
	uniqueMarker,
	waitFor,
	waitForRequestSpan,
} from './utils';

const LOW_LEVEL_SPANS = ['mysqli_query', 'curl_exec', 'fread'];

test.describe('Low-level instrumentation with the PHP extension', () => {
	test.skip(!EXTENSION_ENABLED, 'Needs the OpenTelemetry PHP extension (OPA_E2E_EXTENSION=1).');

	test('A slow database query gets a child span with the obfuscated statement', async ({
		request,
	}) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=slow_query&marker=${marker}`);

		const requestSpan = await waitForRequestSpan(marker);
		const querySpan = await waitFor('the query span', () =>
			spansOfTrace(requestSpan.traceId).find((span) => span.name === 'mysqli_query'),
		);

		expect(querySpan.attributes['opa.db.system']).toBe('mysql');
		expect(querySpan.attributes['opa.db.operation']).toBe('SELECT');
		// The query is `SELECT SLEEP(0.3)`: the value is replaced before it is sent.
		expect(querySpan.attributes['opa.db.statement']).toBe('SELECT SLEEP(?)');
		expect(Number(querySpan.attributes['opa.db.duration_ms'])).toBeGreaterThanOrEqual(300);
		expect(spansOfTrace(requestSpan.traceId).map((span) => span.spanId)).toContain(
			querySpan.parentSpanId,
		);

		expect(Number(requestSpan.attributes['opa.db.total_count'])).toBeGreaterThan(1);
		expect(Number(requestSpan.attributes['opa.db.slow_count'])).toBe(1);
	});

	test('A slow query with a long quoted value is obfuscated too', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=slow_long_query&marker=${marker}`);

		const requestSpan = await waitForRequestSpan(marker);
		const querySpan = await waitFor('the query span', () =>
			spansOfTrace(requestSpan.traceId).find((span) => span.name === 'mysqli_query'),
		);

		// The debug log check at the end of the run fails if this query causes a PHP notice.
		expect(querySpan.attributes['opa.db.statement']).toBe('SELECT SLEEP(?), ?');
	});

	test('A fast request has query statistics but no query spans', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?marker=${marker}`);

		const requestSpan = await waitForRequestSpan(marker);
		expect(Number(requestSpan.attributes['opa.db.total_count'])).toBeGreaterThan(0);
		expect(Number(requestSpan.attributes['opa.db.slow_count'])).toBe(0);
		expect(
			spansOfTrace(requestSpan.traceId).filter((span) => span.name === 'mysqli_query'),
		).toHaveLength(0);
	});

	test('A slow outgoing request gets a client span', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=slow_http&marker=${marker}`);

		// The inner request carries the marker too, so match the scenario as well.
		const requestSpan = await waitForRequestSpan(`opa_e2e=slow_http&marker=${marker}`);
		const clientSpan = await waitFor('the outgoing request span', () =>
			spansOfTrace(requestSpan.traceId).find(
				(span) =>
					span.name === 'curl_exec' &&
					String(span.attributes['opa.http.url']).includes(`marker=inner-${marker}`),
			),
		);

		expect(clientSpan.kind).toBe(SPAN_KIND.CLIENT);
		// The page it requests sleeps for 300 ms.
		expect(Number(clientSpan.attributes['opa.http.duration_ms'])).toBeGreaterThanOrEqual(300);
		expect(Number(clientSpan.attributes['opa.http.status_code'])).toBeGreaterThanOrEqual(200);
		expect(Number(requestSpan.attributes['opa.http.slow_count'])).toBeGreaterThanOrEqual(1);
	});

	test('A slow file read gets a span', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=slow_file&marker=${marker}`);

		const requestSpan = await waitForRequestSpan(marker);
		const readSpan = await waitFor('the file read span', () =>
			spansOfTrace(requestSpan.traceId).find((span) => span.name === 'fread'),
		);

		expect(readSpan.attributes['opa.io.operation']).toBe('fread');
		expect(Number(readSpan.attributes['opa.io.duration_ms'])).toBeGreaterThanOrEqual(300);
		expect(Number(requestSpan.attributes['opa.io.total_count'])).toBeGreaterThan(0);
		expect(Number(requestSpan.attributes['opa.io.slow_count'])).toBe(1);
	});
});

test.describe('Low-level instrumentation without the PHP extension', () => {
	test.skip(EXTENSION_ENABLED, 'Only applies when the PHP extension is not installed.');

	test('Slow operations are not traced, and the request still is', async ({ request }) => {
		const marker = uniqueMarker();
		const response = await request.get(`/?opa_e2e=slow_query&marker=${marker}`);
		expect(response.status()).toBe(200);

		const requestSpan = await waitForRequestSpan(marker);
		expect(requestSpan.attributes['opa.db.total_count']).toBeUndefined();
		expect(
			spansOfTrace(requestSpan.traceId).filter((span) => LOW_LEVEL_SPANS.includes(span.name)),
		).toHaveLength(0);
	});
});
