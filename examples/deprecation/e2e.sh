#!/usr/bin/env bash
# End-to-end check: Deprecation, Sunset and Link on every response of a deprecated endpoint, 410 after the sunset date, the dates in OpenAPI.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f vendor/autoload.php ]] || { echo "fail: vendor/ is missing, run composer install first" >&2; exit 1; }
source ../ci/lib.sh
rm -rf temp/cache log
serve 8103

request "$BASE/api/v1/customers"
expect_status 200 "customers"
expect_header 'Deprecation: @1793491200' "customers"
expect_header 'Sunset: Tue, 30 Jun 2099 00:00:00 GMT' "customers"
expect_header 'Link: <https://api.example.com/docs/migrate-v2>; rel="deprecation"' "customers"
expect_header 'Link: </api/v2/customers>; rel="successor-version"' "customers"
expect_body '{"customers":[]}' "customers"
ok "#[DeprecatedEndpoint] sends the three headers on a successful response"

request "$BASE/api/v1/orders"
expect_status 401 "orders without a key"
expect_header 'Deprecation: @1793491200' "401"
expect_header 'Sunset: Tue, 30 Jun 2099 00:00:00 GMT' "401"
expect_header 'Link: </api/v2/orders>; rel="successor-version"' "401"
ok "the 401 of the authorization has the headers too"

for i in 1 2; do
    request -H 'X-Api-Key: key-a' "$BASE/api/v1/orders"
    expect_status 200 "orders $i"
    expect_header 'Deprecation: @1793491200' "orders $i"
done
ok "deprecation: in neon has the same keys and the same headers"

request -H 'X-Api-Key: key-a' "$BASE/api/v1/orders"
expect_status 429 "third order"
expect_header 'Retry-After:' "429"
expect_header 'Deprecation: @1793491200' "429"
expect_header 'Sunset: Tue, 30 Jun 2099 00:00:00 GMT' "429"
ok "the 429 of the rate limit has the headers too"

request "$BASE/api/v1/invoices"
expect_status 410 "invoices"
expect_header 'Deprecation: @1577836800' "410"
expect_header 'Sunset: Wed, 30 Jun 2021 00:00:00 GMT' "410"
expect_header 'Link: </api/v2/orders>; rel="successor-version"' "410"
expect_body '"This api endpoint is gone"' "410"
ok "api.deprecation.gone answers 410 Gone from the sunset date on, with the headers"

request -H 'X-Api-Key: key-a' "$BASE/api/v2/orders"
expect_status 200 "replacement"
no_header 'Deprecation' "replacement"
no_header 'Sunset' "replacement"
ok "the replacement has no deprecation headers"

request "$BASE/api/v1/openapi"
expect_status 200 "openapi"
expect_body '"x-sunset":"2099-06-30"' "openapi"
expect_body '"x-sunset":"2021-06-30"' "openapi"
expect_body 'Deprecated since 2026-11-01. Stops working on 2099-06-30. Use GET /api/v2/customers instead. Migration guide: https://api.example.com/docs/migrate-v2' "openapi"
ok "OpenAPI has deprecated, x-sunset and a note with the dates"
