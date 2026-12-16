import { test, expect } from '@playwright/test';
import { SPAN_KIND, readSpans, spansOfTrace, uniqueMarker, waitFor, waitForRequestSpan } from './utils';

const CRON_SERVICE_NAME = 'otelpress-e2e-cron';

test.describe('Hooks, outgoing requests, and cron', () => {
	test('A slow hook gets a child span', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=slow_hook&marker=${marker}`);

		const requestSpan = await waitForRequestSpan(marker);
		const hookSpan = await waitFor('the slow hook span', () =>
			spansOfTrace(requestSpan.traceId).find((span) => span.name === 'hook.init'),
		);

		expect(hookSpan.parentSpanId).toBe(requestSpan.spanId);
		expect(hookSpan.attributes['opa.hook.name']).toBe('init');
		// The callback sleeps for 150 ms.
		expect(Number(hookSpan.attributes['opa.hook.duration_ms'])).toBeGreaterThanOrEqual(150);
		const durationMs = Number(hookSpan.endTimeUnixNano - hookSpan.startTimeUnixNano) / 1e6;
		expect(durationMs).toBeGreaterThanOrEqual(150);
	});

	test('A slow callback on a hook that runs late gets exactly one child span', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=slow_late_hook&marker=${marker}`);

		const requestSpan = await waitForRequestSpan(marker);
		await waitFor('the slow hook span', () =>
			spansOfTrace(requestSpan.traceId).find((span) => span.name === 'hook.wp'),
		);

		expect(spansOfTrace(requestSpan.traceId).filter((span) => span.name === 'hook.wp')).toHaveLength(1);
	});

	// Known issue (#17): when a timed hook has a single callback, removing it to wrap it empties the
	// hook, WordPress discards the hook object, and the "already wrapped" marker is set on the
	// discarded one. The callback is wrapped again on `wp_loaded` and reported twice.
	test.fixme('A slow callback that is the only one on its hook gets exactly one child span', async ({
		request,
	}) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=sleep&marker=${marker}`);

		const requestSpan = await waitForRequestSpan(marker);
		await waitFor('the slow hook span', () =>
			spansOfTrace(requestSpan.traceId).find((span) => span.name === 'hook.wp'),
		);

		expect(spansOfTrace(requestSpan.traceId).filter((span) => span.name === 'hook.wp')).toHaveLength(1);
	});

	test('A fast hook does not get a child span', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?marker=${marker}`);

		const requestSpan = await waitForRequestSpan(marker);
		expect(
			spansOfTrace(requestSpan.traceId).filter((span) => span.name.startsWith('hook.')),
		).toHaveLength(0);
	});

	test('A request the site makes to itself continues the same trace', async ({ request }) => {
		const marker = uniqueMarker();
		await request.get(`/?opa_e2e=http&marker=${marker}`);

		const outer = await waitFor('the outer request span', () =>
			readSpans().find(
				(span) =>
					span.kind === SPAN_KIND.SERVER &&
					String(span.attributes['http.target']).includes(`opa_e2e=http&marker=${marker}`),
			),
		);
		const inner = await waitFor('the inner request span', () =>
			readSpans().find(
				(span) =>
					span.kind === SPAN_KIND.SERVER &&
					String(span.attributes['http.target']).includes(`marker=inner-${marker}`),
			),
		);

		expect(inner.traceId).toBe(outer.traceId);
		expect(inner.parentSpanId).not.toBe('');
		expect(inner.spanId).not.toBe(outer.spanId);
	});

	test('A cron run is reported under the cron service, with a span for the slow task', async ({
		request,
	}) => {
		const marker = uniqueMarker();
		// Only a task that ran after this point counts, not one from an earlier run of the tests.
		const startedAt = BigInt(Date.now() - 1000) * 1000000n;
		await request.get(`/?opa_e2e=schedule_cron&marker=${marker}`);
		await request.get('/wp-cron.php?doing_wp_cron');

		const taskSpan = await waitFor('the cron task span', () =>
			readSpans().find(
				(span) =>
					span.name === 'cron.task.opa_e2e_cron_task' &&
					span.startTimeUnixNano > startedAt,
			),
		);
		const cronRun = spansOfTrace(taskSpan.traceId).find((span) => span.spanId === taskSpan.parentSpanId);

		expect(taskSpan.resource['service.name']).toBe(CRON_SERVICE_NAME);
		expect(taskSpan.attributes['opa.cron.hook']).toBe('opa_e2e_cron_task');
		expect(taskSpan.attributes['opa.cron.schedule']).toBe('single');
		expect(cronRun?.name).toBe('WordPress: Cron Run');
		expect(cronRun?.attributes['opa.http.request.type']).toBe('cron');
	});
});
