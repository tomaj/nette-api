#!/usr/bin/env bash
# Helpers for the e2e.sh scripts: start the PHP built-in server and assert on HTTP responses.
# Sourced, not run. Needs php and curl.

# serve [port]: starts php -S for public/ in the background and waits until it accepts connections.
# Can be called more than once (with different ports and environment), $BASE points to the last one.
# The servers are stopped when the script exits.
SERVERS=()
serve() {
    PORT="${1:-8080}"
    BASE="http://127.0.0.1:$PORT"
    mkdir -p temp log
    # Job control puts the server into a process group of its own, for stop_servers. Killing only the
    # master is not enough: outside Linux and FreeBSD its workers stay alive and keep the port.
    set -m
    PHP_CLI_SERVER_WORKERS=4 php -S "127.0.0.1:$PORT" -t public public/index.php > "log/server-$PORT.log" 2>&1 &
    SERVERS+=("$!")
    set +m
    trap stop_servers EXIT
    for _ in $(seq 1 50); do
        php -r 'exit(@fsockopen("127.0.0.1", (int) $argv[1]) ? 0 : 1);' "$PORT" 2>/dev/null && return 0
        sleep 0.1
    done
    echo "fail: the PHP web server did not start" >&2
    cat "log/server-$PORT.log" >&2
    exit 1
}

# stop_servers: stops the servers started by serve and waits until they are gone, so their ports are free again
stop_servers() {
    local server
    for server in "${SERVERS[@]}"; do
        kill -- "-$server" 2>/dev/null || true
    done
    # wait sees only the masters and takes the "Terminated" messages of bash, the workers are not children of this shell
    wait "${SERVERS[@]}" 2>/dev/null || true
    for server in "${SERVERS[@]}"; do
        for _ in $(seq 1 50); do
            kill -0 -- "-$server" 2>/dev/null || break
            sleep 0.1
        done
    done
}

# avoid_minute_edge: waits for the next minute when it starts soon, so the requests of a test stay in one fixed window of a minute
avoid_minute_edge() {
    local second=$((10#$(date +%S)))
    if ((second >= 50)); then
        sleep $((61 - second))
    fi
}

# request <curl args...>: runs curl, sets $STATUS, $BODY and $HEADERS
request() {
    local out
    out="$(mktemp)"
    HEADERS="$(curl -sS -D - -o "$out" -w '' "$@")"
    STATUS="$(printf '%s' "$HEADERS" | head -n1 | awk '{print $2}')"
    BODY="$(cat "$out")"
    rm -f "$out"
}

# expect_status <code> <name>
expect_status() {
    if [[ "$STATUS" != "$1" ]]; then
        echo "fail: $2: expected HTTP $1, got $STATUS" >&2
        echo "$BODY" >&2
        exit 1
    fi
}

# expect_body <fixed string> <name>
expect_body() {
    if [[ "$BODY" != *"$1"* ]]; then
        echo "fail: $2: body does not contain $1" >&2
        echo "$BODY" >&2
        exit 1
    fi
}

# expect_header <fixed string, case-insensitive> <name>
expect_header() {
    if ! printf '%s' "$HEADERS" | grep -qiF -- "$1"; then
        echo "fail: $2: headers do not contain $1" >&2
        printf '%s\n' "$HEADERS" >&2
        exit 1
    fi
}

# no_header <fixed string, case-insensitive> <name>
no_header() {
    if printf '%s' "$HEADERS" | grep -qiF -- "$1"; then
        echo "fail: $2: headers contain $1" >&2
        printf '%s\n' "$HEADERS" >&2
        exit 1
    fi
}

ok() {
    echo "ok: $1"
}
