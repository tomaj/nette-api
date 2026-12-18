# ETag and conditional requests

An article with its version as the `ETag`: `304 Not Modified` for `GET` and `HEAD`, `412 Precondition Failed` for a write with a stale `If-Match`, and the `api: caching:` defaults.

Documentation: [tomaj.github.io/nette-api/guide/caching](https://tomaj.github.io/nette-api/guide/caching)

## Run it

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
curl -i "http://127.0.0.1:8000/api/v1/articles/detail?id=1"
curl -i "http://127.0.0.1:8000/api/v1/articles/detail?id=1" -H 'If-None-Match: "v1"'
curl -i -X PUT "http://127.0.0.1:8000/api/v1/articles/detail?id=1" -H 'If-Match: "v1"' -d 'title=New title'
```

## Test it

```bash
./e2e.sh
```

`e2e.sh` starts the PHP built-in server on port 8094 and checks the validators, the `304` and `412` answers, `HEAD`, the defaults of `api: caching:` and the OpenAPI document with curl. CI runs it against the current code of the library with `examples/ci/example.sh etag`.
