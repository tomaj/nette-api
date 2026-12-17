#!/usr/bin/env bash
# End-to-end check: endpoints let in the roles and the permissions of Nette Security, 401 for nobody and 403 for the wrong one.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f vendor/autoload.php ]] || { echo "fail: vendor/ is missing, run composer install first" >&2; exit 1; }
source ../ci/lib.sh
rm -rf temp/cache
serve 8103
DENIED='{"status":"error","message":"Access denied"}'

# call <token or ''> <curl args...>
call() {
    local token="$1"
    shift
    if [[ -n "$token" ]]; then
        request -H "Authorization: Bearer $token" "$@"
    else
        request "$@"
    fi
}

call admin-token "$BASE/api/v1/reports"
expect_status 200 "admin reads the report"
expect_body '{"articles":1,"readers":1280}' "admin reads the report"
call editor-token "$BASE/api/v1/reports"
expect_status 403 "editor reads the report"
expect_body "$DENIED" "editor reads the report"
ok "#[Authorize(role: 'admin')] lets the admin in and answers 403 to an editor"

call '' "$BASE/api/v1/reports"
expect_status 401 "no token"
expect_body '"message":"Authorization header HTTP_Authorization is not set"' "no token"
call wrong-token "$BASE/api/v1/reports"
expect_status 401 "unknown token"
expect_body "\"message\":\"Token doesn't exists or isn't active\"" "unknown token"
ok "nobody signed in answers 401, not 403"

call wrong-token -H 'Accept: application/problem+json' "$BASE/api/v1/reports"
expect_status 401 "unknown token, problem details"
expect_header 'Content-Type: application/problem+json' "unknown token, problem details"
expect_body '"title":"Unauthorized"' "unknown token, problem details"
expect_body '"status":401' "unknown token, problem details"
call editor-token -H 'Accept: application/problem+json' "$BASE/api/v1/reports"
expect_status 403 "editor reads the report, problem details"
expect_header 'Content-Type: application/problem+json' "editor reads the report, problem details"
expect_body '"title":"Forbidden"' "editor reads the report, problem details"
expect_body '"status":403' "editor reads the report, problem details"
expect_body '"detail":"Access denied"' "editor reads the report, problem details"
ok "a client that asks for application/problem+json gets the 401 and the 403 as problem details"

call reader-token "$BASE/api/v1/articles"
expect_status 200 "reader lists"
call chief-token "$BASE/api/v1/articles"
expect_status 200 "chief lists, the role inherits the permission"
call reader-token -X POST "$BASE/api/v1/articles/edit"
expect_status 403 "reader edits"
expect_body "$DENIED" "reader edits"
call editor-token -X POST "$BASE/api/v1/articles/edit"
expect_status 200 "editor edits"
expect_body '{"status":"edited","by":"Emil"}' "the handler reads the identity"
call admin-token -X POST "$BASE/api/v1/articles/edit"
expect_status 200 "admin edits, the ACL allows an admin everything"
ok "#[Authorize(resource: 'article', privilege: ...)] asks the ACL of the application"

call chief-token -X POST "$BASE/api/v1/articles/publish"
expect_status 200 "chief publishes"
expect_body '{"status":"published"}' "chief publishes"
call editor-token -X POST "$BASE/api/v1/articles/publish"
expect_status 403 "editor passes only the role rule"
call admin-token -X POST "$BASE/api/v1/articles/publish"
expect_status 403 "admin passes only the ACL rule"
ok "two #[Authorize] attributes: both must pass"

call chief-token "$BASE/api/v1/me"
expect_status 200 "me"
expect_body '{"id":3,"roles":["editor","chief"],"name":"Clara"}' "identity from the token"
call '' "$BASE/api/v1/me"
expect_status 401 "me without a token"
ok "the identity resolver turns the token into an identity the handler reads"

call printer-token "$BASE/api/v1/me"
expect_status 200 "a token of nobody, no rules"
expect_body '{"id":null,"roles":null,"name":null}' "a token of nobody, no rules"
call printer-token "$BASE/api/v1/articles"
expect_status 401 "a token of nobody, rules"
expect_body '"message":"Caller identity is not known"' "a token of nobody, rules"
ok "a valid token that belongs to nobody passes an endpoint without rules and answers 401 where rules are"

call chief-token -X DELETE "$BASE/api/v1/articles"
expect_status 200 "chief deletes"
expect_body '{"status":"deleted"}' "chief deletes"
call editor-token -X DELETE "$BASE/api/v1/articles"
expect_status 403 "editor deletes"
ok "the authorize key in neon limits an endpoint without an attribute"

request "$BASE/api/v1/openapi"
expect_status 200 "openapi"
SPEC="$BODY"
# operation <method> <path>: $BODY becomes that one operation of the spec, so a check cannot pass on the text of another endpoint
operation() {
    BODY="$(php -r 'echo json_encode(json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR)["paths"][$argv[2]][$argv[1]] ?? null, JSON_UNESCAPED_SLASHES);' "$1" "$2" <<< "$SPEC")"
}
# absent <fixed string> <name>
absent() {
    if [[ "$BODY" == *"$1"* ]]; then
        echo "fail: $2: body contains $1" >&2
        echo "$BODY" >&2
        exit 1
    fi
}

operation delete /api/v1/articles
expect_body '"security":[{"Bearer":[]}],"x-acl":[{"resource":"article","privilege":"delete"}]' "the neon rule next to the scheme of the token"
expect_body '"401":{' "401 of an endpoint with a rule"
expect_body '"403":{"description":"Access denied"' "403 of an endpoint with a rule"
operation post /api/v1/articles/publish
expect_body '"security":[{"Bearer":[]}],"x-acl":[{"role":"editor"},{"resource":"article","privilege":"publish"}]' "both attribute rules next to the scheme of the token"
expect_body '"403":{"description":"Access denied"' "403 of an endpoint with two rules"
ok "OpenAPI lists 401, 403, the bearer scheme and the rules as x-acl on the operation they belong to"

operation get /api/v1/me
expect_body '"security":[{"Bearer":[]}]' "the token of an endpoint without rules"
expect_body '"401":{' "401 of an endpoint without rules"
absent '"x-acl"' "an endpoint without rules"
absent '"403"' "an endpoint without rules"
operation get /api/v1/openapi
expect_body '"responses":{' "the public operation"
absent '"security"' "the public operation"
absent '"x-acl"' "the public operation"
absent '"401"' "the public operation"
absent '"403"' "the public operation"
ok "an endpoint without rules has no 403 and no x-acl, the public one no security and no 401 either"
