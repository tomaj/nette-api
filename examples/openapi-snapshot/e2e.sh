#!/usr/bin/env bash
# End-to-end check: api:openapi:export --check passes on the committed snapshot, fails with a diff after
# an API change, and the same API shows its spec in a Scalar page and a Redoc page.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f vendor/autoload.php ]] || { echo "fail: vendor/ is missing, run composer install first" >&2; exit 1; }
source ../ci/lib.sh
rm -rf temp/cache log

# console <expected exit code> <name> <arguments...>: runs the command, sets $STATUS and $BODY like request()
console() {
    local expected="$1" name="$2"
    shift 2
    set +e
    BODY="$(php bin/console api:openapi:export "$@" 2>&1)"
    STATUS=$?
    set -e
    if [[ "$STATUS" != "$expected" ]]; then
        echo "fail: $name: expected exit code $expected, got $STATUS" >&2
        echo "$BODY" >&2
        exit 1
    fi
}

console 0 "check of the committed snapshot" --check
expect_body 'The OpenAPI spec is up to date with' "up to date message"
ok "--check passes on the committed openapi.yaml"

# the files are put back below, so the example in the checkout stays as it is when the test passes
cp openapi.yaml openapi.committed.yaml
cp app/Api/BookListHandler.php BookListHandler.committed.php
sed -i.bak "s/'List books'/'List all books'/" app/Api/BookListHandler.php
rm -f app/Api/BookListHandler.php.bak
rm -rf temp/cache

console 1 "check after a change" --check
expect_body "-      summary: 'List books'" "removed line"
expect_body "+      summary: 'List all books'" "added line"
expect_body 'update the snapshot with: api:openapi:export' "hint"
ok "--check exits with 1 and prints a diff after the summary of an endpoint changes"

console 0 "export" --format=json --output=openapi.json
expect_body 'Wrote the json spec to' "export message"
[[ "$(php -r 'echo json_decode(file_get_contents("openapi.json"), true)["paths"]["/api/v1/books"]["get"]["summary"];')" == "List all books" ]] \
    || { echo "fail: openapi.json does not have the new summary" >&2; exit 1; }
ok "--format=json --output writes the spec as JSON"

console 0 "update the snapshot"
console 0 "check of the updated snapshot" --check
cmp -s openapi.yaml openapi.committed.yaml && { echo "fail: the snapshot was not updated" >&2; exit 1; }
ok "exporting again updates the snapshot and --check passes"

mv openapi.committed.yaml openapi.yaml
mv BookListHandler.committed.php app/Api/BookListHandler.php
rm -f openapi.json
rm -rf temp/cache

serve 8101

request "$BASE/api/v1/openapi"
expect_status 200 "OpenAPI JSON"
expect_body '"title":"Bookshelf API"' "OpenAPI JSON"
expect_body '"summary":"List books"' "OpenAPI JSON"
ok "GET /api/v1/openapi serves the spec the pages load"

request "$BASE/api/v1/docs"
expect_status 200 "Scalar page"
expect_header 'Content-Type: text/html' "Scalar content type"
expect_body '<script id="api-reference" data-url="/api/v1/openapi"></script>' "Scalar spec URL"
expect_body 'cdn.jsdelivr.net/npm/@scalar/api-reference@' "Scalar script"
expect_body '<title>Bookshelf API</title>' "Scalar title"
ok "GET /api/v1/docs is a Scalar page for /api/v1/openapi (api.openapi.ui)"

request "$BASE/api/v1/redoc"
expect_status 200 "Redoc page"
expect_header 'Content-Type: text/html' "Redoc content type"
expect_body '<redoc spec-url="/api/v1/openapi"></redoc>' "Redoc spec URL"
expect_body '<script type="module" src="https://cdn.jsdelivr.net/npm/redoc@' "Redoc script (a module, the 3.x bundle needs one)"
ok "GET /api/v1/redoc is a Redoc page for /api/v1/openapi (RedocHandler)"
