# Pagination

Offset pagination (`/products`, `page` and `limit`) and cursor pagination with a typed input (`/events`, `cursor` and `limit`), both with the `data`, `meta` and `links` response, the `Link` header and the OpenAPI wrapper schema.

Documentation: [tomaj.github.io/nette-api/examples/pagination](https://tomaj.github.io/nette-api/examples/pagination)

## Run it

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
curl -i "http://127.0.0.1:8000/api/v1/products?page=2&limit=5"
curl -i "http://127.0.0.1:8000/api/v1/events?limit=5"
```

## Test it

```bash
./e2e.sh
```

`e2e.sh` starts the PHP built-in server on port 8093 and checks the defaults, the limits and the `400` answers, the `Link` header, following the cursors forward and back, a changed cursor and the OpenAPI document with curl. CI runs it against the current code of the library with `examples/ci/example.sh pagination`.
