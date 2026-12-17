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
expect_body '"x-acl":[{"role":"editor"},{"resource":"article","privilege":"publish"}]' "rules in OpenAPI"
expect_body '"x-acl":[{"resource":"article","privilege":"delete"}]' "neon rule in OpenAPI"
expect_body '"403":{"description":"Access denied"' "403 in OpenAPI"
expect_body '"401":' "401 in OpenAPI"
expect_body '"security":[{"Bearer":[]}]' "the scheme of the token"
ok "OpenAPI lists 401, 403, the bearer scheme and the rules of each endpoint as x-acl"
