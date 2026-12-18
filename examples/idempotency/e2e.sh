#!/usr/bin/env bash
# End-to-end check: a repeated POST and PATCH is answered again, a different body gets 422, a missing required key 400,
# a concurrent request 409, a key expires, a 500 is not kept, two callers never share a key, and an endpoint without
# idempotency ignores the header.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f vendor/autoload.php ]] || { echo "fail: vendor/ is missing, run composer install first" >&2; exit 1; }
source ../ci/lib.sh
# the ledger, the kept responses and their lock files
rm -rf temp
# a second web server for the two requests at the same time; both use temp/, so they share the kept responses
serve 8105
OTHER="$BASE"
serve 8103

alice=(-H 'Authorization: Bearer alice-token')
bob=(-H 'Authorization: Bearer bob-token')
json=(-H 'Content-Type: application/json')

# same_body <expected body> <name>
same_body() {
    if [[ "$BODY" != "$1" ]]; then
        echo "fail: $2: expected the body $1" >&2
        echo "$BODY" >&2
        exit 1
    fi
}

# replayed <expected body> <name>: the last response is the kept one
replayed() {
    same_body "$1" "$2"
    expect_header 'Idempotent-Replayed: true' "$2"
}

# ledger <fixed string> <name>: how many times a handler ran
ledger() {
    request "$BASE/api/v1/ledger"
    expect_status 200 "ledger"
    expect_body "$1" "$2"
}

order_1=(-X POST "${alice[@]}" "${json[@]}" -H 'Idempotency-Key: order-1' -d '{"item":"book","quantity":2}' "$BASE/api/v1/orders")
request "${order_1[@]}"
expect_status 201 "first order"
same_body '{"id":1,"item":"book","quantity":2}' "first order"
no_header 'Idempotent-Replayed' "first order"
request "${order_1[@]}"
expect_status 201 "repeated order"
replayed '{"id":1,"item":"book","quantity":2}' "repeated order"
ledger '"orders":1' "repeated order"
ok "a repeated POST /orders gets the first response with Idempotent-Replayed: true, one order exists"

update_1=(-X PATCH "${alice[@]}" "${json[@]}" -H 'Idempotency-Key: update-1' -d '{"id":1,"add":3}' "$BASE/api/v1/orders")
request "${update_1[@]}"
expect_status 200 "first update"
same_body '{"id":1,"item":"book","quantity":5}' "first update"
no_header 'Idempotent-Replayed' "first update"
request "${update_1[@]}"
expect_status 200 "repeated update"
replayed '{"id":1,"item":"book","quantity":5}' "repeated update"
ledger '"updates":1' "repeated update"
ok "a repeated PATCH /orders gets the first response, the pieces were added once"

for id in 2 3; do
    request -X POST "${alice[@]}" "${json[@]}" -d '{"item":"pen","quantity":1}' "$BASE/api/v1/orders"
    expect_status 201 "order without a key"
    same_body "{\"id\":$id,\"item\":\"pen\",\"quantity\":1}" "order without a key"
    no_header 'Idempotent-Replayed' "order without a key"
done
ledger '"orders":3' "orders without a key"
ok "without the header every POST /orders makes an order"

request -X POST "${alice[@]}" "${json[@]}" -H 'Idempotency-Key: order-1' -d '{"item":"book","quantity":20}' "$BASE/api/v1/orders"
expect_status 422 "another body"
same_body '{"status":"error","message":"This Idempotency-Key was already used with a different request."}' "another body"
no_header 'Idempotent-Replayed' "another body"
ledger '"orders":3' "another body"
request "${order_1[@]}"
expect_status 201 "the first body again"
replayed '{"id":1,"item":"book","quantity":2}' "the first body again"
ok "the same key with another body gets 422, the kept response stays"

request -X POST "${alice[@]}" -d 'order=1' -d 'amount=25' "$BASE/api/v1/payments"
expect_status 400 "payment without a key"
expect_body 'Idempotency-Key' "payment without a key"
ledger '"payments":0' "payment without a key"
ok "POST /payments without its required Idempotency-Key gets 400, nothing was paid"

# two requests with one key at the same time: the payment takes 1.5 seconds, so one of them finds the other one running.
# Each goes to a server of its own: one worker of the PHP web server can accept two connections that arrive together,
# and then it answers them one after the other
payment_1=(-X POST "${alice[@]}" -H 'Idempotency-Key: payment-1' -d 'order=1' -d 'amount=25')
answers="$(mktemp -d)"
curl -sS -w ' %{http_code}\n' "${payment_1[@]}" "$BASE/api/v1/payments" > "$answers/1" &
one=$!
curl -sS -w ' %{http_code}\n' "${payment_1[@]}" "$OTHER/api/v1/payments" > "$answers/2" &
wait "$one" "$!"
# whichever came first was paid: the answers are compared in the order of their text, not of their arrival
both="$(sort "$answers/1" "$answers/2")"
rm -rf "$answers"
if [[ "$both" != '{"payment":1,"order":"1","amount":"25"} 201
{"status":"error","message":"A request with this Idempotency-Key is still being processed."} 409' ]]; then
    echo "fail: concurrent payments: expected one 201 and one 409, got" >&2
    echo "$both" >&2
    exit 1
fi
ledger '"payments":1' "concurrent payments"
request "${payment_1[@]}" "$BASE/api/v1/payments"
expect_status 201 "payment after it finished"
replayed '{"payment":1,"order":"1","amount":"25"}' "payment after it finished"
ledger '"payments":1' "payment after it finished"
ok "of two requests with one key at the same time one gets 409, afterwards the key gets the kept response, one payment exists"

quote_1=(-X POST "${alice[@]}" -H 'Idempotency-Key: quote-1' -d 'item=book' "$BASE/api/v1/quotes")
request "${quote_1[@]}"
expect_status 201 "first quote"
same_body '{"quote":1,"item":"book","price":12.5}' "first quote"
request "${quote_1[@]}"
expect_status 201 "repeated quote"
replayed '{"quote":1,"item":"book","price":12.5}' "repeated quote"
# past the ttl of two seconds
sleep 3
request "${quote_1[@]}"
expect_status 201 "quote after its ttl"
same_body '{"quote":2,"item":"book","price":12.5}' "quote after its ttl"
no_header 'Idempotent-Replayed' "quote after its ttl"
request "${order_1[@]}"
expect_status 201 "order after the same wait"
replayed '{"id":1,"item":"book","quantity":2}' "order after the same wait"
ok "POST /quotes keeps a response for its ttl of 2 seconds, then the key runs the handler again; an order is kept for 24 hours"

shipment_1=(-X POST "${alice[@]}" -H 'Idempotency-Key: shipment-1' -d 'order=1' "$BASE/api/v1/shipments")
request "${shipment_1[@]}"
expect_status 500 "first shipment"
no_header 'Idempotent-Replayed' "first shipment"
request "${shipment_1[@]}"
expect_status 201 "shipment retry"
same_body '{"shipment":1,"order":"1","attempt":2}' "shipment retry"
no_header 'Idempotent-Replayed' "shipment retry"
request "${shipment_1[@]}"
expect_status 201 "shipment after its success"
replayed '{"shipment":1,"order":"1","attempt":2}' "shipment after its success"
ledger '"shipmentAttempts":2' "shipments"
ok "a 500 is not kept: the retry with the same key runs again, its success is kept"

missing=(-X PATCH "${alice[@]}" "${json[@]}" -H 'Idempotency-Key: update-2' -d '{"id":99,"add":1}' "$BASE/api/v1/orders")
request "${missing[@]}"
expect_status 404 "unknown order"
same_body '{"status":"error","message":"Order 99 does not exist"}' "unknown order"
no_header 'Idempotent-Replayed' "unknown order"
request "${missing[@]}"
expect_status 404 "unknown order again"
replayed '{"status":"error","message":"Order 99 does not exist"}' "unknown order again"
ok "a 404 of the handler is kept like a success"

# the same key from two callers, with different bodies: one scope for both would answer bob with 422
request -X POST "${alice[@]}" "${json[@]}" -H 'Idempotency-Key: same-key' -d '{"item":"lamp","quantity":1}' "$BASE/api/v1/orders"
expect_status 201 "alice, same-key"
same_body '{"id":4,"item":"lamp","quantity":1}' "alice, same-key"
request -X POST "${bob[@]}" "${json[@]}" -H 'Idempotency-Key: same-key' -d '{"item":"desk","quantity":1}' "$BASE/api/v1/orders"
expect_status 201 "bob, same-key"
same_body '{"id":5,"item":"desk","quantity":1}' "bob, same-key"
no_header 'Idempotent-Replayed' "bob, same-key"
# the other order, with the same body: one scope for both would send alice the order of bob
chairs='{"item":"chair","quantity":4}'
request -X POST "${bob[@]}" "${json[@]}" -H 'Idempotency-Key: same-key-2' -d "$chairs" "$BASE/api/v1/orders"
expect_status 201 "bob, same-key-2"
same_body '{"id":6,"item":"chair","quantity":4}' "bob, same-key-2"
request -X POST "${alice[@]}" "${json[@]}" -H 'Idempotency-Key: same-key-2' -d "$chairs" "$BASE/api/v1/orders"
expect_status 201 "alice, same-key-2"
same_body '{"id":7,"item":"chair","quantity":4}' "alice, same-key-2"
no_header 'Idempotent-Replayed' "alice, same-key-2"
# and each one gets their own response again
request -X POST "${alice[@]}" "${json[@]}" -H 'Idempotency-Key: same-key' -d '{"item":"lamp","quantity":1}' "$BASE/api/v1/orders"
replayed '{"id":4,"item":"lamp","quantity":1}' "alice again, same-key"
request -X POST "${bob[@]}" "${json[@]}" -H 'Idempotency-Key: same-key' -d '{"item":"desk","quantity":1}' "$BASE/api/v1/orders"
replayed '{"id":5,"item":"desk","quantity":1}' "bob again, same-key"
request -X POST "${bob[@]}" "${json[@]}" -H 'Idempotency-Key: same-key-2' -d "$chairs" "$BASE/api/v1/orders"
replayed '{"id":6,"item":"chair","quantity":4}' "bob again, same-key-2"
request -X POST "${alice[@]}" "${json[@]}" -H 'Idempotency-Key: same-key-2' -d "$chairs" "$BASE/api/v1/orders"
replayed '{"id":7,"item":"chair","quantity":4}' "alice again, same-key-2"
ledger '"orders":7' "two callers"
ok "two callers with the same Idempotency-Key get their own responses, never the response or the 422 of the other"

request -X PATCH "${alice[@]}" "${json[@]}" -H 'Idempotency-Key: same-key' -d '{"id":4,"add":1}' "$BASE/api/v1/orders"
expect_status 200 "same-key with PATCH"
same_body '{"id":4,"item":"lamp","quantity":2}' "same-key with PATCH"
no_header 'Idempotent-Replayed' "same-key with PATCH"
request -X POST "${alice[@]}" -H 'Idempotency-Key: same-key' -d 'item=lamp' "$BASE/api/v1/quotes"
expect_status 201 "same-key on /quotes"
same_body '{"quote":3,"item":"lamp","price":12.5}' "same-key on /quotes"
no_header 'Idempotent-Replayed' "same-key on /quotes"
ok "a key belongs to one method and one path"

for note in 1 2; do
    request -X POST "${alice[@]}" -H 'Idempotency-Key: note-1' -d 'text=hello' "$BASE/api/v1/notes"
    expect_status 201 "note $note"
    same_body "{\"note\":$note,\"text\":\"hello\"}" "note $note"
    no_header 'Idempotent-Replayed' "note $note"
done
ok "POST /notes has no idempotency, so it ignores the header and runs every time"

request "$BASE/api/v1/openapi"
expect_status 200 "OpenAPI"
# one line per operation: what the document says about its idempotency. Idempotent-Replayed is on the responses a handler
# declares in outputs(), the quotes and the shipments declare none
operations="$(php -r '
    $spec = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    foreach ($spec["paths"] as $path => $methods) {
        foreach ($methods as $method => $operation) {
            $key = array_values(array_filter($operation["parameters"] ?? [], fn (array $parameter): bool => $parameter["name"] === "Idempotency-Key"))[0] ?? null;
            $replayed = array_keys(array_filter($operation["responses"], fn (array $response): bool => isset($response["headers"]["Idempotent-Replayed"])));
            echo strtoupper($method), " ", $path, ": key ", $key === null ? "none" : ($key["in"] . ($key["required"] ?? false ? " required" : " optional")),
                ", replayed ", implode(" ", $replayed) ?: "none",
                ", 409 ", isset($operation["responses"]["409"]) ? "yes" : "no",
                ", 422 ", isset($operation["responses"]["422"]) ? "yes" : "no", "\n";
        }
    }
' <<< "$BODY")"
expected='POST /api/v1/orders: key header optional, replayed 201, 409 yes, 422 yes
PATCH /api/v1/orders: key header optional, replayed 200 404, 409 yes, 422 yes
POST /api/v1/quotes: key header optional, replayed none, 409 yes, 422 yes
POST /api/v1/shipments: key header optional, replayed none, 409 yes, 422 yes
POST /api/v1/notes: key none, replayed none, 409 no, 422 no
GET /api/v1/ledger: key none, replayed none, 409 no, 422 no
GET /api/v1/openapi: key none, replayed none, 409 no, 422 no
POST /api/v1/payments: key header required, replayed 201, 409 yes, 422 yes'
if [[ "$operations" != "$expected" ]]; then
    echo "fail: OpenAPI: the operations are described as" >&2
    echo "$operations" >&2
    exit 1
fi
ok "the OpenAPI document has the Idempotency-Key header, Idempotent-Replayed, 409 and 422 on the idempotent operations only"
