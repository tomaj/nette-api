# Tracy panel

The Nette API panel of the Tracy Bar: the matched endpoint, authorization, params, rate limit, CORS, timing, request and response of each call, with secrets masked.

Documentation: [tomaj.github.io/nette-api/examples/tracy-panel](https://tomaj.github.io/nette-api/examples/tracy-panel)

## Run it

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
```

Open `http://127.0.0.1:8000/`, press a button and open the **API** tab in the `AJAX` row of the Tracy Bar.

## Test it

```bash
./e2e.sh
```

`e2e.sh` starts the PHP built-in server on port 8101 and reads the panel of five calls, then starts it in production mode on port 8102 and checks that there is none. CI runs it against the current code of the library with `examples/ci/example.sh tracy-panel`.
