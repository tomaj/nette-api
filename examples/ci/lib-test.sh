#!/usr/bin/env bash
# Checks how lib.sh stops its servers: none of their processes keeps a port after the script that
# started them ended, and the server of another running script is left alone.
set -euo pipefail
ci="$(cd "$(dirname "$0")" && pwd)"
work="$(mktemp -d)"
cd "$work"
source "$ci/lib.sh"
mkdir public
echo '<?php echo "ok";' > public/index.php
cat > script.sh <<'SCRIPT'
set -euo pipefail
source "$1/lib.sh"
serve "$2"
serve "$3"
request "$BASE/"
expect_status 200 "server of the script"
eval "$4"
SCRIPT

free_port() {
    php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); echo substr(strrchr(stream_socket_get_name($s, false), ":"), 1);'
}

# expect_free <port> <name>: every process of a server holds its listening socket, so the port is free only when all are gone
expect_free() {
    if ! php -r 'exit(@stream_socket_server("tcp://127.0.0.1:" . $argv[1]) ? 0 : 1);' "$1"; then
        echo "fail: $2: port $1 is still taken" >&2
        exit 1
    fi
}

# expect_stopped <exit code> <command> <name>: runs script.sh with two servers and the command at its end
expect_stopped() {
    local first second code=0
    first="$(free_port)"
    second="$(free_port)"
    # the outer redirection takes the message of bash about a terminated script
    { bash script.sh "$ci" "$first" "$second" "$2" 2> script.log; } 2> /dev/null || code=$?
    if [[ "$code" != "$1" ]]; then
        echo "fail: $3: expected exit code $1, got $code" >&2
        cat script.log >&2
        exit 1
    fi
    expect_free "$first" "$3"
    expect_free "$second" "$3"
    request "$BASE/"
    expect_status 200 "$3: server of the other script"
    ok "$3"
}

# the other script is this one
serve "$(free_port)"
trap 'stop_servers; rm -rf "$work"' EXIT

expect_stopped 0 'true' "a script that passes stops its servers and no other"
expect_stopped 1 'expect_status 500 "wrong"' "a script that fails stops its servers and no other"
expect_stopped 143 'kill -TERM $$' "a terminated script stops its servers and no other"
