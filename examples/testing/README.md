# Testing

PHPUnit tests that call an endpoint through `ApiTester`: the response, the params, the output schema, the authorization and the rate limit, without a web server. `tests/tests.neon` puts fake tokens, a still clock and an in-memory storage in place of the application's services.

Documentation: [tomaj.github.io/nette-api/examples/testing](https://tomaj.github.io/nette-api/examples/testing)

## Run it

```bash
composer install
vendor/bin/phpunit
```

## Test it

```bash
./e2e.sh
```

`e2e.sh` runs the PHPUnit tests, then starts the PHP built-in server on port 8096 for one request. CI runs it against the current code of the library with `examples/ci/example.sh testing`.
