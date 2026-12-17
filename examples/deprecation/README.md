# Deprecation

Announce the end of an endpoint to the clients of the API. A deprecated endpoint sends `Deprecation` (RFC 9745), `Sunset` (RFC 8594) and `Link` headers on every response, errors included; OpenAPI, the console and the listing show the dates. From the sunset date on, `api.deprecation.gone: true` answers 410 Gone.

- `/customers` and `/invoices` use `#[DeprecatedEndpoint]` on the handler class (`/invoices` is past its sunset date).
- `/orders` of version 1 uses `deprecation:` in neon, with the same keys.
- `/orders` of version 2 is the replacement and has no headers.

Documentation: [tomaj.github.io/nette-api/examples/deprecation](https://tomaj.github.io/nette-api/examples/deprecation)

Needs nette-api 4.0.

## Run it

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
curl -i http://127.0.0.1:8000/api/v1/customers
```

## Test it

```bash
./e2e.sh
```

`e2e.sh` starts the PHP built-in server on port 8104 and checks every response with curl. CI runs it against the current code of the library with `examples/ci/example.sh deprecation`.
