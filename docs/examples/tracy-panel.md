---
title: 'Example: Tracy panel'
description: 'Runnable Nette API example of the Tracy panel: a page that calls the API with fetch, a match, a refused token, wrong input, an unknown endpoint and a login with masked secrets, and no panel in production.'
---

# Example: Tracy panel

An API of two endpoints with the [Tracy panel](/guide/tracy-panel), and a page whose buttons call it.

<ProjectSource name="tracy-panel" :files="['config/common.neon', 'app/Bootstrap.php', 'public/index.php', 'public/page.html', 'e2e.sh']" />

::: tip Since 4.0.0
The Tracy panel is new in 4.0.0.
:::

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
```

Open `http://127.0.0.1:8000/`, press a button and open the **API** tab in the `AJAX` row of the Tracy Bar.

| Button | What the panel shows |
| --- | --- |
| List users | the matched endpoint, `authorized`, the params and the rate limit |
| Wrong token | `refused` and the message of the authorization |
| Wrong input | the validation errors |
| Unknown endpoint | `no match` and the registered endpoints |
| Log in | the password of the form and the token of the response as `***` |

## The configuration

<<< @/../examples/tracy-panel/config/common.neon{yaml}

## Debug mode

<<< @/../examples/tracy-panel/app/Bootstrap.php

## The test

<<< @/../examples/tracy-panel/e2e.sh{bash}

## FAQ

### How do I turn the panel off?

Set `APP_ENV=production`, which turns debug mode off in this example, or set `api: debug: panel: false`.
