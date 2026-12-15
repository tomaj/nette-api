#!/usr/bin/env bash
# End-to-end check: a TypeScript client (openapi-typescript and openapi-fetch) and a PHP client (OpenAPI
# Generator) are generated from the exported spec and make a call against the running API.
# Needs node, npm and Java (the PHP generator is a Java program) next to php and composer.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f vendor/autoload.php ]] || { echo "fail: vendor/ is missing, run composer install first" >&2; exit 1; }
source ../ci/lib.sh
rm -rf temp/cache log

php bin/console api:openapi:export --check > /dev/null
ok "openapi.yaml is up to date with the API, the clients are generated from it"

serve 8102
export API_URL="$BASE"

(
    cd clients/typescript
    npm install --no-audit --no-fund --silent
    npm run --silent generate > /dev/null
    npm run --silent build
    npm run --silent smoke
)
ok "the TypeScript client compiled and its smoke call passed"

(
    cd clients/php
    npm install --no-audit --no-fund --silent
    npm run --silent generate > /dev/null
    cd generated
    composer install --no-interaction --no-progress --quiet
    cd ..
    php smoke.php
)
ok "the PHP client was generated and its smoke call passed"
