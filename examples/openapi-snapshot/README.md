# OpenAPI snapshot

Export the OpenAPI spec to a file, commit it, and fail CI when the API changes without the snapshot. The same API serves its spec in Scalar and Redoc pages.

Documentation: [tomaj.github.io/nette-api/examples/openapi-snapshot](https://tomaj.github.io/nette-api/examples/openapi-snapshot)

Needs nette-api 4.0 and `symfony/console`.

## Run it

```bash
composer install
php bin/console api:openapi:export            # writes openapi.yaml
php bin/console api:openapi:export --check    # exit 0 when openapi.yaml is up to date, 1 and a diff when not
php -S 127.0.0.1:8000 -t public public/index.php
```

Then open `http://127.0.0.1:8000/api/v1/docs` (Scalar) or `http://127.0.0.1:8000/api/v1/redoc` (Redoc). Both pages load their viewer script from a CDN.

## Test it

```bash
./e2e.sh
```

`e2e.sh` checks the snapshot, changes a handler to see the check fail, updates the snapshot, and starts the PHP built-in server on port 8101 to request both pages. CI runs it against the current code of the library with `examples/ci/example.sh openapi-snapshot`.
