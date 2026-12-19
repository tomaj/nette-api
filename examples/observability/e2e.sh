#!/usr/bin/env bash
# End-to-end check: the request ID in the header, the log and Problem Details, Prometheus metrics behind a token, and spans.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f vendor/autoload.php ]] || { echo "fail: vendor/ is missing, run composer install first" >&2; exit 1; }
source ../ci/lib.sh
rm -rf temp/cache temp/metrics.sqlite log
serve 8103

request -H 'X-Request-Id: order-42' "$BASE/api/v1/hello"
expect_status 200 "hello"
expect_header 'X-Request-Id: order-42' "a valid ID is returned unchanged"
expect_body '"hello":"world"' "hello"
ok "a valid X-Request-Id is kept"

request -H 'X-Request-Id: bad id with spaces' "$BASE/api/v1/hello"
expect_status 200 "invalid id"
if printf '%s' "$HEADERS" | grep -qiF 'bad id with spaces'; then
    echo "fail: an invalid ID was returned" >&2
    exit 1
fi
printf '%s' "$HEADERS" | grep -qiE '^X-Request-Id: [0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}' || { echo "fail: the replacement is not a UUIDv7" >&2; printf '%s\n' "$HEADERS" >&2; exit 1; }
ok "an invalid X-Request-Id is replaced by a UUIDv7"

request -H 'traceparent: 00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01' "$BASE/api/v1/hello"
expect_header 'X-Request-Id: 4bf92f3577b34da6a3ce929d0e0e4736' "traceparent"
ok "a traceparent gives its trace ID"

request -H 'X-Request-Id: crash-7' "$BASE/api/v1/broken"
expect_status 500 "broken"
expect_body '"requestId":"crash-7"' "the Problem Details carry the request ID"
ok "Problem Details carry the request ID"

grep -qF '"request_id":"order-42"' log/api.log || { echo "fail: the logger got no request ID" >&2; cat log/api.log >&2; exit 1; }
ok "the logger gets the request ID"

request "$BASE/api/v1/metrics"
expect_status 401 "metrics without a token"
ok "the metrics endpoint needs a token"

request -H 'Authorization: Bearer scrape-secret-token' "$BASE/api/v1/metrics"
expect_status 200 "metrics"
expect_header 'Content-Type: text/plain' "metrics content type"
expect_body 'shop_http_requests_total{method="GET",route="v1/hello",status="200"} 3' "request counter"
expect_body 'shop_http_requests_total{method="GET",route="v1/broken",status="500"} 1' "failed request counter"
expect_body 'shop_http_request_duration_seconds_bucket' "duration histogram"
ok "Prometheus metrics count the requests"

# the console exporter writes JSON with escaped slashes
grep -qF 'HTTP GET v1\/hello' log/spans.log || { echo "fail: no span was exported" >&2; head -c 600 log/spans.log >&2; exit 1; }
grep -qF '4bf92f3577b34da6a3ce929d0e0e4736' log/spans.log || { echo "fail: the span does not continue the traceparent" >&2; exit 1; }
ok "spans are exported and continue the traceparent"
