#!/usr/bin/env bash
# End-to-end check: ETag, Last-Modified and Cache-Control, 304 for GET and HEAD, 412 for a stale If-Match and the OpenAPI spec.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f vendor/autoload.php ]] || { echo "fail: vendor/ is missing, run composer install first" >&2; exit 1; }
source ../ci/lib.sh
rm -f temp/articles.json
serve 8094

url="$BASE/api/v1/articles/detail?id=1"

# header <name>: the value of a header of the last response
header() {
    printf '%s' "$HEADERS" | tr -d '\r' | grep -i "^$1:" | head -n1 | cut -d' ' -f2-
}

empty_body() {
    [[ -z "$BODY" ]] || { echo "fail: $1: expected no body, got $BODY" >&2; exit 1; }
}

request "$url"
expect_status 200 "detail"
expect_body '"title":"Conditional requests"' "detail"
expect_header 'ETag: "v1"' "detail"
expect_header 'Last-Modified: Thu, 15 Jan 2026 10:00:00 GMT' "detail"
expect_header 'Cache-Control: private, max-age=0, must-revalidate' "detail"
ok "the detail has an ETag, Last-Modified and its own Cache-Control"

request "$url" -H 'If-None-Match: "v1"'
expect_status 304 "strong"
empty_body "strong"
no_header 'Content-Type:' "strong"
expect_header 'ETag: "v1"' "strong"
expect_header 'Cache-Control: private' "strong"
request "$url" -H 'If-None-Match: "other", W/"v1"'
expect_status 304 "weak in a list"
request "$url" -H 'If-None-Match: "v0"'
expect_status 200 "another version"
expect_body '"title":"Conditional requests"' "another version"
ok "If-None-Match with the version answers 304 without a body, another version answers 200"

request "$url" -H 'If-Modified-Since: Thu, 15 Jan 2026 10:00:00 GMT'
expect_status 304 "not modified since"
request "$url" -H 'If-Modified-Since: Wed, 14 Jan 2026 10:00:00 GMT'
expect_status 200 "modified since"
request "$url" -H 'If-Modified-Since: yesterday'
expect_status 200 "not a date"
ok "If-Modified-Since answers 304 only for a date not older than the change"

request --head "$url"
expect_status 200 "head"
empty_body_head="$(curl -sS -X HEAD --max-time 5 --ignore-content-length "$url")"
[[ -z "$empty_body_head" ]] || { echo "fail: head: got a body" >&2; exit 1; }
expect_header 'ETag: "v1"' "head"
request --head "$url" -H 'If-None-Match: "v1"'
expect_status 304 "head with the version"
ok "HEAD sends the headers without a body and answers 304"

request "$BASE/api/v1/articles/list"
expect_status 200 "list"
expect_header 'Cache-Control: no-store' "list"
no_header 'Expires:' "list"
etag="$(header ETag)"
[[ -n "$etag" ]] || { echo "fail: list: no automatic ETag" >&2; exit 1; }
request "$BASE/api/v1/articles/list" -H "If-None-Match: $etag"
expect_status 304 "list with its ETag"
empty_body "list with its ETag"
ok "an endpoint that sets nothing gets no-store and an automatic ETag from api: caching:"

request -X PUT "$url" -H 'If-Match: "v1"' -d 'title=First writer'
expect_status 200 "first writer"
expect_header 'ETag: "v2"' "first writer"
request -X PUT "$url" -H 'If-Match: "v1"' -d 'title=Second writer'
expect_status 412 "stale If-Match"
expect_body 'precondition failed' "stale If-Match"
request -X PUT "$url" -H 'If-Match: W/"v2"' -d 'title=Weak'
expect_status 412 "weak If-Match"
request "$url"
expect_body '"title":"First writer"' "after the refused writes"
request "$BASE/api/v1/articles/list" -H "If-None-Match: $etag"
expect_status 200 "list after a change"
ok "a write with a stale or weak If-Match answers 412 and changes nothing"

request "$BASE/api/v1/openapi"
expect_status 200 "openapi"
expect_body '"304":{"description":"Not modified' "openapi"
expect_body '"412":{"description":"Precondition failed' "openapi"
expect_body '"ETag":{"description":"Version of the returned data' "openapi"
expect_body '"default":"private, max-age=0, must-revalidate"' "openapi"
ok "OpenAPI documents the caching headers, 304 and 412"
