# Idempotency

A retried `POST` or `PATCH` with the same `Idempotency-Key` header gets the first response instead of running the handler twice: orders with an optional key, payments with a required one (`#[Idempotent(required: true)]`), quotes kept for two seconds only, a shipment that fails once and notes without idempotency.

Documentation: [tomaj.github.io/nette-api/examples/idempotency](https://tomaj.github.io/nette-api/examples/idempotency)

Needs nette-api 4.0.

## Run it

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
curl -i -X POST -H "Authorization: Bearer alice-token" -H "Content-Type: application/json" \
    -H "Idempotency-Key: 0b9f3c1e" -d '{"item":"book","quantity":2}' http://127.0.0.1:8000/api/v1/orders
```

Run the `curl` again: the response is the same and has `Idempotent-Replayed: true`, and `GET /api/v1/ledger` still counts one order.

## Test it

```bash
./e2e.sh
```

`e2e.sh` starts the PHP built-in server on port 8103, and a second one on port 8105 for the two requests at the same time, and checks every response with curl. CI runs it against the current code of the library with `examples/ci/example.sh idempotency`.
