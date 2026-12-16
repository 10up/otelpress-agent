#!/bin/sh
# Starts or stops the OpenTelemetry Collector used by the end-to-end tests.
# WordPress reaches it at http://host.docker.internal:4328.

set -e

NAME="otelpress-e2e-collector"
IMAGE="otel/opentelemetry-collector-contrib:0.167.0"
PORT="${OPA_E2E_COLLECTOR_PORT:-4328}"
DIR="$(cd "$(dirname "$0")/.." && pwd)/tests/e2e/collector"

case "$1" in
	start)
		docker rm -f "$NAME" > /dev/null 2>&1 || true
		mkdir -p "$DIR/output"
		: > "$DIR/output/telemetry.jsonl"
		docker run -d --name "$NAME" \
			--user "$(id -u):$(id -g)" \
			-p "$PORT:4318" \
			-v "$DIR/config.yaml:/etc/otelcol-contrib/config.yaml:ro" \
			-v "$DIR/output:/output" \
			"$IMAGE" > /dev/null
		echo "Collector listening on port $PORT, writing to tests/e2e/collector/output/telemetry.jsonl"
		;;
	stop)
		docker rm -f "$NAME" > /dev/null 2>&1 || true
		;;
	*)
		echo "Usage: $0 start|stop" >&2
		exit 1
		;;
esac
