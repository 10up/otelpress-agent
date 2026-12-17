import { test, expect } from '@playwright/test';
import { SERVICE_NAME, SPAN_KIND, STATUS, uniqueMarker, waitForRequestSpan } from './utils';

test.describe('Request tracing', () => {
	test('The front page produces a server span with the resource and HTTP attributes', async ({
		request,
	}) => {
		const marker = uniqueMarker();
		const response = await request.get(`/?marker=${marker}`);
		expect(response.status()).toBe(200);

		const span = await waitForRequestSpan(marker);

		expect(span.name).toBe('WordPress: Default Home');
		expect(span.kind).toBe(SPAN_KIND.SERVER);
		expect(span.statusCode).toBe(STATUS.OK);
		expect(span.traceId).toMatch(/^[0-9a-f]{32}$/);
		expect(span.spanId).toMatch(/^[0-9a-f]{16}$/);
		expect(span.endTimeUnixNano).toBeGreaterThan(span.startTimeUnixNano);

		expect(span.resource['service.name']).toBe(SERVICE_NAME);
		expect(span.resource['deployment.environment']).toBe('e2e');
		expect(span.resource['telemetry.sdk.language']).toBe('php');

		expect(span.attributes['http.method']).toBe('GET');
		expect(span.attributes['http.host']).toBe('localhost:8889');
		expect(span.attributes['http.target']).toBe(`/?marker=${marker}`);
		expect(Number(span.attributes['http.status_code'])).toBe(200);
	});

	test('A single post is named after its template', async ({ request }) => {
		const marker = uniqueMarker();
		const response = await request.get(`/hello-world/?marker=${marker}`);
		expect(response.status()).toBe(200);

		const span = await waitForRequestSpan(marker);
		expect(span.name).toBe('WordPress: Single - post');
		expect(Number(span.attributes['http.status_code'])).toBe(200);
	});

	test('A missing page is traced as a 404', async ({ request }) => {
		const marker = uniqueMarker();
		const response = await request.get(`/this-page-does-not-exist/?marker=${marker}`);
		expect(response.status()).toBe(404);

		const span = await waitForRequestSpan(marker);
		expect(span.name).toBe('WordPress: 404');
		expect(Number(span.attributes['http.status_code'])).toBe(404);
	});

	test('A REST API request is named after its route', async ({ request }) => {
		const marker = uniqueMarker();
		const response = await request.get(`/wp-json/wp/v2/posts?marker=${marker}`);
		expect(response.status()).toBe(200);

		const span = await waitForRequestSpan(marker);
		expect(span.name).toBe('WordPress: REST API - wp/v2/posts');
	});

	test('The login screen is traced', async ({ request }) => {
		const marker = uniqueMarker();
		const response = await request.get(`/wp-login.php?marker=${marker}`);
		expect(response.status()).toBe(200);

		const span = await waitForRequestSpan(marker);
		expect(span.name).toContain('/wp-login.php');
		expect(span.attributes['http.method']).toBe('GET');
	});

	test('A POST request records its method', async ({ request }) => {
		const marker = uniqueMarker();
		await request.post(`/wp-login.php?marker=${marker}`, {
			form: { log: 'nobody', pwd: 'wrong-password' },
		});

		const span = await waitForRequestSpan(marker);
		expect(span.attributes['http.method']).toBe('POST');
	});

	test('Each request gets its own trace', async ({ request }) => {
		const first = uniqueMarker();
		const second = uniqueMarker();
		await request.get(`/?marker=${first}`);
		await request.get(`/?marker=${second}`);

		const firstSpan = await waitForRequestSpan(first);
		const secondSpan = await waitForRequestSpan(second);
		expect(firstSpan.traceId).not.toBe(secondSpan.traceId);
	});

	test('An incoming traceparent header is continued', async ({ request }) => {
		const marker = uniqueMarker();
		const traceId = '0af7651916cd43dd8448eb211c80319c';
		const parentId = 'b7ad6b7169203331';
		await request.get(`/?marker=${marker}`, {
			headers: { traceparent: `00-${traceId}-${parentId}-01` },
		});

		const span = await waitForRequestSpan(marker);
		expect(span.traceId).toBe(traceId);
		expect(span.parentSpanId).toBe(parentId);
	});
});
