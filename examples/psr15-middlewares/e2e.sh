#!/usr/bin/env bash
# End-to-end check: global, version and endpoint PSR-15 middlewares, and a third-party one.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f vendor/autoload.php ]] || { echo "fail: vendor/ is missing, run composer install first" >&2; exit 1; }
source ../ci/lib.sh
rm -rf temp/cache log
serve 8100

# a PSR-7 answer goes out with the Content-Type Nette sends at the start replaced, never with two
one_content_type() {
    local count
    count="$(printf '%s' "$HEADERS" | grep -ciE '^content-type:' || true)"
    if [[ "$count" != "1" ]]; then
        echo "fail: $1: expected exactly one Content-Type, got $count" >&2
        printf '%s\n' "$HEADERS" >&2
        exit 1
    fi
}

request "$BASE/api/v1/notes"
expect_status 200 "v1 notes"
expect_header 'X-Response-Time:' "v1 notes"
expect_header 'X-Request-Id:' "v1 notes"
expect_header 'Sunset: Thu, 01 Jul 2027 00:00:00 GMT' "v1 notes"
no_header 'Cache-Control: public' "v1 notes"
ok "the global middlewares and the one of version 1 ran"

request -H 'X-Request-Id: abc-123' "$BASE/api/v2/notes"
expect_status 200 "v2 notes"
expect_header 'X-Response-Time:' "v2 notes"
expect_header 'X-Request-Id: abc-123' "v2 notes"
expect_header 'Cache-Control: public, max-age=60' "v2 notes"
one_content_type "v2 notes"
no_header 'Sunset:' "v2 notes"
ok "version 2 has no Sunset, its endpoint sends Cache-Control, the request id of the client is kept"

request "$BASE/api/v2/whoami"
expect_status 200 "whoami"
expect_body '"endpoint":"v2/whoami"' "the endpoint attribute"
expect_body '"requestId":"' "the attribute of a middleware"
one_content_type "whoami"
ok "a handler with the PSR-7 request reads the attributes of the pipeline"

request "$BASE/api/v2/unknown"
expect_status 404 "unknown endpoint"
expect_header 'X-Request-Id:' "unknown endpoint"
ok "an unknown endpoint is answered 404 and the global middlewares still run"
