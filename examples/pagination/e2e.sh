#!/usr/bin/env bash
# End-to-end check: offset and cursor pagination, the limits, signed cursors, the Link header and the OpenAPI spec.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f vendor/autoload.php ]] || { echo "fail: vendor/ is missing, run composer install first" >&2; exit 1; }
source ../ci/lib.sh
serve 8093

# link_header <rel>: the URL of a rel of the Link header of the last response, empty when it has none
link_header() {
    printf '%s' "$HEADERS" | tr -d '\r' | grep -i '^link:' | tr ',' '\n' | sed -n "s/^[^<]*<\\([^>]*\\)>; rel=\"$1\".*/\\1/p"
}

request "$BASE/api/v1/products"
expect_status 200 "defaults"
expect_body '"meta":{"limit":10,"total":23,"page":1,"pages":3}' "defaults"
expect_body '"links":{"first":"' "defaults"
expect_header 'rel="next"' "defaults"
expect_header 'rel="last"' "defaults"
no_header 'rel="prev"' "defaults"
ok "without params the default limit applies, the first page has next and last links"

request "$BASE/api/v1/products?page=3&limit=10"
expect_body '"data":[{"id":21,"name":"Product 21"},{"id":22,"name":"Product 22"},{"id":23,"name":"Product 23"}]' "last page"
expect_header 'rel="prev"' "last page"
no_header 'rel="next"' "last page"
ok "the last page has three items, a prev link and no next link"

request "$BASE/api/v1/products?page=2&limit=5"
expect_body '{"id":6,"name":"Product 6"}' "limit 5"
next="$(link_header next)"
request "$next"
expect_body '{"id":11,"name":"Product 11"}' "next link"
ok "the next link of the Link header opens the next page"

request "$BASE/api/v1/products?limit=21"
expect_status 400 "limit over the max"
expect_body 'limit must be at most 20.' "limit over the max"
request "$BASE/api/v1/products?page=0"
expect_status 400 "page 0"
expect_body 'page must be a whole number from 1.' "page 0"
request "$BASE/api/v1/products?page=abc"
expect_status 400 "page abc"
ok "a limit over the max, page 0 and page abc answer 400"

request "$BASE/api/v1/products?page=9&limit=10"
expect_status 200 "past the end"
expect_body '"data":[]' "past the end"
ok "a page past the end answers an empty list"

request "$BASE/api/v1/events?limit=5"
expect_status 200 "first events"
expect_body '"data":[{"id":1,"title":"Event 1"}' "first events"
expect_body '"prev_cursor":null' "first events"
no_header 'rel="prev"' "first events"
next="$(link_header next)"
[[ -n "$next" ]] || { echo "fail: the first events page has no next link" >&2; exit 1; }
ok "the first cursor page has a signed next cursor and no prev"

request "$next"
expect_status 200 "second events"
expect_body '{"id":6,"title":"Event 6"}' "second events"
prev="$(link_header prev)"
request "$prev"
expect_body '{"id":1,"title":"Event 1"}' "prev link"
ok "the next link continues after the last item and the prev link goes back"

request "$next"
request "$(link_header next)"
expect_body '"data":[{"id":11,"title":"Event 11"},{"id":12,"title":"Event 12"}]' "last events"
expect_body '"next_cursor":null' "last events"
no_header 'rel="next"' "last events"
ok "the last cursor page has no next cursor"

cursor="${next#*cursor=}"
cursor="${cursor%%&*}"
payload="${cursor%%.*}"
request "$BASE/api/v1/events?cursor=${payload}x.${cursor#*.}"
expect_status 400 "changed payload"
expect_body 'cursor is not valid.' "changed payload"
request "$BASE/api/v1/events?cursor=${cursor%?}A"
expect_status 400 "changed signature"
request "$BASE/api/v1/events?cursor=${payload}"
expect_status 400 "unsigned"
ok "a cursor with a changed payload or signature, or without one, answers 400"

request "$BASE/api/v1/events?limit=0"
expect_status 400 "typed limit 0"
request "$BASE/api/v1/events?limit=21"
expect_status 400 "typed limit over the max"
expect_body 'limit must be at most 20.' "typed limit over the max"
ok "the typed input has the same limits"

request "$BASE/api/v1/openapi"
expect_status 200 "openapi"
expect_body '"/api/v1/products"' "openapi"
expect_body '"name":"page"' "openapi"
expect_body '"Link":{"description":"Links to the first, previous and next page, and to the last page of a list with page numbers, RFC 8288"' "openapi"
expect_body '"next_cursor"' "openapi"
ok "OpenAPI documents the params, the wrapper schema and the Link header"
