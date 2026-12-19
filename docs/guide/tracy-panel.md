---
title: Debugging with Tracy
description: The Nette API panel in the Tracy Bar shows the matched endpoint, authorization, params, validation errors, rate limit, CORS, timing, request and response of an API call, with secrets masked. It is on only in debug mode.
---

# Debugging with Tracy

In debug mode a panel in the Tracy Bar shows what happened in an API request: which endpoint matched, why it was refused, what the params were and what was sent back.

::: tip Since 4.0.0
The panel is new in 4.0.0, and [tracy/tracy](https://tracy.nette.org) became optional.
:::

![The API panel of a successful GET /api/v1/users: endpoint, authorization with a masked identity, params, rate limit, CORS, timing, request with a masked token, and response](/tracy-panel.png)

## Turn it on

With the [DI extension](/guide/di-extension) the panel is on when the application is in debug mode. Two keys change it:

```yaml
api:
	debug:
		panel: %debugMode%   # the default; false turns the panel off
		bodyPreview: 4 kB    # how much of a request or response body is shown, 0 shows none
```

Without the extension, give the panel to the presenter:

```yaml
services:
	apiPresenter:
		factory: Tomaj\NetteApi\Presenters\ApiPresenter
		setup:
			- setDebugPanel(Tomaj\NetteApi\Tracy\ApiPanel())
```

The panel collects only when Tracy is enabled, not in production mode, and shows its bar. Otherwise nothing is collected, whatever the configuration says.

## Where you see it

Tracy adds its bar to HTML pages, not to a JSON response. You see the panel:

- on a page with the Tracy Bar that calls the API with `fetch` or `XMLHttpRequest` from the same origin: the call gets its own `AJAX` row in the bar, with an **API** tab,
- in the bluescreen of an exception, as the **API request** section.

A call from `curl` or another application has no bar to show it in. The [Tracy panel example](/examples/tracy-panel) has a page with buttons that call the API.

## What it shows

| Section | Content |
| --- | --- |
| Endpoint | method, version, path and handler; when nothing matched, the registered endpoints |
| Authorization | class, result, error message and identity; with [role and ACL rules](/guide/nette-security), the rules of the endpoint and the decision: allowed, denied by which rule, or not checked because the caller was not let in |
| Params | the validated params the handler got |
| Validation errors | why the input was refused |
| Exceptions | what was thrown, by whichever step |
| Rate limit | every policy, whether it accepted the request and what is left |
| CORS | the setting, the origin of the request and the decision |
| Timing | params, authorization, handler, output check and the total |
| Request | the request ID, URL, headers, query, form fields, files, or the raw body |
| Response | status, headers and a preview of the body |

A raw body and a response body are previewed only for JSON and form data, because other formats cannot be masked.

A `304 Not Modified` shows the `ETag`, `Last-Modified` and `Cache-Control` the response sends and no body; a `412 Precondition Failed` shows its error answer. See [Caching and conditional requests](/guide/caching).

## Secrets

The panel masks with the same rules as the [request log](/guide/logging#masking): the masked headers and query parameters, the names your API key authorizations read, and the masking mode. Params, form fields and body keys with such a name are masked too, and a masked value of four or more characters is also hidden where it turns up elsewhere, such as in an exception message.

::: warning Only this panel is masked
Tracy's other panels and its bluescreen still show raw headers, `$_GET`, parameters and variables. Never use debug mode where others can reach it. A secret in a field with a name the masking does not know is shown: add its name to the [masked names](/guide/logging#masking).
:::

## Without Tracy

`tracy/tracy` is only suggested by the library. To use the panel, `DebuggerConfigurator` or Tracy logging, require it in your project:

```bash
composer require tracy/tracy
```

Without it there is no panel, `DebuggerConfigurator` hides error details and skips the output check as in production, and errors the library logs go to PHP's `error_log`.

## FAQ

### Why is there no API tab?

Check that debug mode is on, that the call was made from a page with the Tracy Bar on the same origin, and that `api.debug.panel` is not `false`. Without the DI extension, `setDebugPanel()` has to be called.

### Does it slow down production?

No. In production mode no trace is created and the steps of the request record nothing.
