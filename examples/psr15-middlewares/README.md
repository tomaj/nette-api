# PSR-15 middlewares

Standard PSR-15 middlewares for every endpoint, for one API version and for one endpoint, with `middlewares/response-time` as a third-party one and three small middlewares of your own.

Documentation: [tomaj.github.io/nette-api/examples/psr15-middlewares](https://tomaj.github.io/nette-api/examples/psr15-middlewares)

## Run it

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
curl -i http://127.0.0.1:8000/api/v1/notes
curl -i -H 'X-Request-Id: abc-123' http://127.0.0.1:8000/api/v2/notes
curl -i http://127.0.0.1:8000/api/v2/whoami
```

## Test it

```bash
./e2e.sh
```

`e2e.sh` starts the PHP built-in server on port 8100 and checks every response with curl. CI runs it against the current code of the library with `examples/ci/example.sh psr15-middlewares`.
