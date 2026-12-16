import fs from 'fs';
import path from 'path';
import { randomUUID } from 'crypto';
import { execFileSync } from 'child_process';

/**
 * File the OpenTelemetry Collector writes everything it receives to, one OTLP/JSON
 * export request per line. See tests/e2e/collector/config.yaml.
 */
export const TELEMETRY_FILE = path.resolve(
	import.meta.dirname,
	'../collector/output/telemetry.jsonl',
);

export const SERVICE_NAME = 'otelpress-e2e';

/**
 * Whether the tests site runs with the OpenTelemetry PHP extension, which provides the
 * database, file, and outgoing request spans. Set by `OPA_E2E_EXTENSION=1`, the same
 * variable bin/setup-e2e-env.sh uses to install it.
 */
export const EXTENSION_ENABLED = process.env.OPA_E2E_EXTENSION === '1';

export type AttributeValue = string | number | boolean | null;

export interface Span {
	name: string;
	traceId: string;
	spanId: string;
	parentSpanId: string;
	kind: number;
	startTimeUnixNano: bigint;
	endTimeUnixNano: bigint;
	statusCode: number;
	statusMessage: string;
	attributes: Record<string, AttributeValue>;
	resource: Record<string, AttributeValue>;
	events: { name: string; attributes: Record<string, AttributeValue> }[];
}

export interface LogRecord {
	body: AttributeValue;
	severityText: string;
	severityNumber: number;
	traceId: string;
	spanId: string;
	attributes: Record<string, AttributeValue>;
	resource: Record<string, AttributeValue>;
}

/** OTLP span kinds. */
export const SPAN_KIND = { INTERNAL: 1, SERVER: 2, CLIENT: 3 };

/** OTLP status codes. */
export const STATUS = { UNSET: 0, OK: 1, ERROR: 2 };

/**
 * A marker that is unique to one test, sent in the URL so the test can find its own
 * request among everything else the site sends to the collector.
 */
export const uniqueMarker = (): string => `opa-e2e-${randomUUID()}`;

/* eslint-disable @typescript-eslint/no-explicit-any */
const toValue = (value: any): AttributeValue => {
	if (!value) {
		return null;
	}
	if ('stringValue' in value) {
		return value.stringValue;
	}
	if ('intValue' in value) {
		return Number(value.intValue);
	}
	if ('doubleValue' in value) {
		return Number(value.doubleValue);
	}
	if ('boolValue' in value) {
		return Boolean(value.boolValue);
	}
	return JSON.stringify(value);
};

const toAttributes = (list: any[] | undefined): Record<string, AttributeValue> =>
	Object.fromEntries((list || []).map((item) => [item.key, toValue(item.value)]));

const readExports = (): any[] => {
	if (!fs.existsSync(TELEMETRY_FILE)) {
		return [];
	}
	return fs
		.readFileSync(TELEMETRY_FILE, 'utf8')
		.split('\n')
		.filter((line) => line.trim() !== '')
		.flatMap((line) => {
			try {
				return [JSON.parse(line)];
			} catch {
				// The collector may be in the middle of writing the last line.
				return [];
			}
		});
};

/** Every span the collector has received so far. */
export const readSpans = (): Span[] =>
	readExports().flatMap((exported) =>
		(exported.resourceSpans || []).flatMap((resourceSpans: any) => {
			const resource = toAttributes(resourceSpans.resource?.attributes);
			return (resourceSpans.scopeSpans || []).flatMap((scopeSpans: any) =>
				(scopeSpans.spans || []).map(
					(span: any): Span => ({
						name: span.name,
						traceId: span.traceId,
						spanId: span.spanId,
						parentSpanId: span.parentSpanId || '',
						kind: span.kind || 0,
						startTimeUnixNano: BigInt(span.startTimeUnixNano),
						endTimeUnixNano: BigInt(span.endTimeUnixNano),
						statusCode: span.status?.code || 0,
						statusMessage: span.status?.message || '',
						attributes: toAttributes(span.attributes),
						resource,
						events: (span.events || []).map((event: any) => ({
							name: event.name,
							attributes: toAttributes(event.attributes),
						})),
					}),
				),
			);
		}),
	);

/** Every log record the collector has received so far. */
export const readLogs = (): LogRecord[] =>
	readExports().flatMap((exported) =>
		(exported.resourceLogs || []).flatMap((resourceLogs: any) => {
			const resource = toAttributes(resourceLogs.resource?.attributes);
			return (resourceLogs.scopeLogs || []).flatMap((scopeLogs: any) =>
				(scopeLogs.logRecords || []).map(
					(record: any): LogRecord => ({
						body: toValue(record.body),
						severityText: record.severityText || '',
						severityNumber: record.severityNumber || 0,
						traceId: record.traceId || '',
						spanId: record.spanId || '',
						attributes: toAttributes(record.attributes),
						resource,
					}),
				),
			);
		}),
	);
/* eslint-enable @typescript-eslint/no-explicit-any */

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * Waits until the collector has received what `find` looks for. The agent exports
 * after the response is sent, and the collector writes in batches, so the data
 * arrives a moment after the request finishes.
 */
export const waitFor = async <T>(
	description: string,
	find: () => T | undefined,
	timeout = 15000,
): Promise<T> => {
	const deadline = Date.now() + timeout;
	for (;;) {
		const found = find();
		if (found !== undefined) {
			return found;
		}
		if (Date.now() > deadline) {
			throw new Error(`The collector did not receive ${description} within ${timeout} ms.`);
		}
		await sleep(250);
	}
};

/** Waits for the server span of the request whose URL carried `marker`. */
export const waitForRequestSpan = (marker: string): Promise<Span> =>
	waitFor(`a request span for ${marker}`, () =>
		readSpans().find(
			(span) =>
				span.kind === SPAN_KIND.SERVER &&
				String(span.attributes['http.target'] || '').includes(marker),
		),
	);

/** Every span of one trace received so far. */
export const spansOfTrace = (traceId: string): Span[] =>
	readSpans().filter((span) => span.traceId === traceId);

/** Saved browser session of the administrator, created by global.setup.ts. */
export const ADMIN_STORAGE_STATE = path.resolve(import.meta.dirname, '../.auth/admin.json');

export const SETTINGS_URL = '/wp-admin/options-general.php?page=otelpress-agent';

/** Runs a command in the WordPress container of the tests site and returns its output. */
export const runInWordPress = (...command: string[]): string =>
	execFileSync('npx', ['wp-env', 'run', 'tests-cli', '--', ...command], {
		cwd: path.resolve(import.meta.dirname, '../../..'),
		encoding: 'utf8',
		stdio: ['ignore', 'pipe', 'ignore'],
	});

export const DEBUG_LOG = '/var/www/html/wp-content/debug.log';
