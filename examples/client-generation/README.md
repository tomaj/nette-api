# Client generation

Generate a TypeScript client and a PHP client from the OpenAPI spec that `api:openapi:export` writes, and call the API with them.

Documentation: [tomaj.github.io/nette-api/examples/client-generation](https://tomaj.github.io/nette-api/examples/client-generation)

Needs nette-api 4.0, `symfony/console`, Node.js and Java (the PHP generator is a Java program).

## Run it

```bash
composer install
php bin/console api:openapi:export        # updates openapi.yaml
php -S 127.0.0.1:8000 -t public public/index.php
```

In another terminal:

```bash
cd clients/typescript && npm install && npm run generate && npm run build && API_URL=http://127.0.0.1:8000 npm run smoke
cd ../php && npm install && npm run generate && (cd generated && composer install) && API_URL=http://127.0.0.1:8000 php smoke.php
```

| Client | Generator | Output |
| --- | --- | --- |
| TypeScript | `openapi-typescript` (types) with `openapi-fetch` (calls) | `clients/typescript/generated/schema.d.ts` |
| PHP | OpenAPI Generator `php` | `clients/php/generated/` |

## Test it

```bash
./e2e.sh
```

`e2e.sh` checks that `openapi.yaml` is up to date, starts the PHP built-in server on port 8102, generates both clients and runs a smoke call with each. CI runs it against the current code of the library with `examples/ci/example.sh client-generation`.
