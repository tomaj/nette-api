#!/usr/bin/env bash
# End-to-end check: the Tracy panel of API requests in debug mode, and nothing of it in production mode.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f vendor/autoload.php ]] || { echo "fail: vendor/ is missing, run composer install first" >&2; exit 1; }
source ../ci/lib.sh
rm -rf temp/cache log
serve 8101

jar="$(mktemp)"
call=0

# panel <curl args...>: calls the API as the page does, then reads the API panel Tracy made for the call into $PANEL
panel() {
    call=$((call + 1))
    local id="nettepanel$call"
    request -c "$jar" -b "$jar" -H "X-Tracy-Ajax: $id" "$@"
    PANEL="$(curl -sS -c "$jar" -b "$jar" "$BASE/?_tracy_bar=content-ajax.$id" | php api-panel.php)"
}

# expect_panel <fixed string> <name>
expect_panel() {
    if [[ "$PANEL" != *"$1"* ]]; then
        echo "fail: $2: the panel does not contain $1" >&2
        printf '%s\n' "$PANEL" >&2
        exit 1
    fi
}

# no_panel <fixed string> <name>
no_panel() {
    if [[ "$PANEL" == *"$1"* ]]; then
        echo "fail: $2: the panel contains $1" >&2
        printf '%s\n' "$PANEL" >&2
        exit 1
    fi
}

token='Authorization: Bearer demo-secret-token'

panel -H "$token" "$BASE/api/v1/users?role=admin&api_key=demo-query-key"
expect_status 200 "users"
expect_panel 'API GET /api/v1/users 200' "users"
expect_panel 'App\Api\UserListHandler' "the handler"
expect_panel 'authorized' "authorization"
expect_panel 'accepted, 59 of 60 left' "rate limit"
expect_panel 'no Access-Control-Allow-Origin sent' "CORS"
expect_panel 'Total' "timing"
expect_panel 'Ada' "response body"
no_panel 'demo-secret-token' "the token is masked"
no_panel 'demo-query-key' "the query parameter is masked"
ok "a matched endpoint is shown with its secrets masked"

panel "$BASE/api/v1/orders"
expect_status 404 "unknown endpoint"
expect_panel 'no match' "unknown endpoint"
expect_panel 'GET v1/users' "candidates"
ok "no match lists the registered endpoints"

panel -H 'Authorization: Bearer wrong-secret-token' "$BASE/api/v1/users?role=admin"
expect_status 401 "wrong token"
expect_panel 'refused' "wrong token"
expect_panel "Token doesn't exists" "the message of the authorization"
no_panel 'wrong-secret-token' "a refused token is masked"
ok "a failed authorization is shown with its message"

panel -H "$token" "$BASE/api/v1/users?role=guest"
expect_status 400 "wrong input"
expect_panel 'Field contains not available value(s)' "validation errors"
ok "wrong input is shown with its validation errors"

panel -d 'email=ada@example.com&password=demo-password' "$BASE/api/v1/login"
expect_status 200 "login"
expect_panel 'ada@example.com' "processed params"
no_panel 'demo-password' "the password is masked"
no_panel 'demo-access-token' "the token of the response is masked"
ok "form fields and response fields with secret names are masked"

stop_servers
SERVERS=()
rm -rf temp/cache
APP_ENV=production serve 8102
request -c "$jar" -b "$jar" -H 'X-Tracy-Ajax: nettepanelprod' -H "$token" "$BASE/api/v1/users?role=admin"
expect_status 200 "production"
expect_body '"name":"Ada"' "production answer"
no_header 'X-Tracy-Ajax' "production has no Tracy"
request -c "$jar" -b "$jar" "$BASE/?_tracy_bar=content-ajax.nettepanelprod"
if [[ "$BODY" == *'ApiPanel'* ]]; then
    echo "fail: production serves the panel" >&2
    exit 1
fi
ok "production mode has no panel"
rm -f "$jar"
