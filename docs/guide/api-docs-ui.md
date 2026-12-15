---
title: API docs UI
description: 'Show the OpenAPI spec of your Nette API in a modern page with ScalarHandler or RedocHandler, with the viewer script from a CDN or from your own server.'
---

# API docs UI

::: tip Since 4.0.0
`ScalarHandler`, `RedocHandler` and `api.openapi.ui` are new in 4.0.0.
:::

`OpenApiHandler` serves the spec as data. `ScalarHandler` and `RedocHandler` serve an HTML page that loads that spec in a viewer: [Scalar](https://scalar.com) or [Redoc](https://redocly.com/redoc). They are optional and sit next to the [web console](/guide/console), which stays the way to send requests with a form.

The page is small: the title, the address of the spec and one script tag. The browser loads the spec and the viewer, so the handler needs no other service and no template engine.

## With the DI extension

```yaml
api:
	openapi:
		version: 1
		ui:
			type: scalar
			spec: /api/v1/openapi
			title: Bookshelf API
	endpoints:
		- {method: GET, version: 1, package: openapi, handler: Tomaj\NetteApi\Handlers\OpenApiHandler, authorization: false}
```

`GET /api/v1/docs` now shows the Scalar page. The extension registers the page as an endpoint without authorization and without a rate limit, even when `api.defaults` sets them, because a browser cannot send a token when it opens a link. The page holds only the address of the spec. If you protect the endpoint of `OpenApiHandler`, a browser cannot load the spec for the page either, so the pages suit a public spec.

| Key | Default | Meaning |
| --- | --- | --- |
| `type` | `null` | `scalar` or `redoc`. The page is registered only when it is set. |
| `spec` | none, required | The address the browser loads the spec from: the URL of your `OpenApiHandler` endpoint. |
| `title` | `API documentation` | The title of the page. |
| `version` | `api.openapi.version` | The version in the URL of the page. One of the two is required. |
| `package`, `action` | `docs`, none | The rest of the URL: `GET /api/v{version}/docs`. |
| `scriptUrl` | pinned CDN build | The address of the viewer script, see [Assets](#assets). |
| `scriptIntegrity` | hash of the default script | The `integrity` attribute of the script tag. |

One `ui` section registers one page. For a second viewer register its handler as an endpoint, as below.

## Without the extension

Register the handler like any other, with the address of the spec as the first argument:

```yaml
services:
	- Tomaj\NetteApi\Handlers\ScalarHandler(/api/v1/openapi, Bookshelf API)
	- Tomaj\NetteApi\Handlers\RedocHandler(/api/v1/openapi, Bookshelf API)
```

```php
$apiDecider->addApi(new EndpointIdentifier('GET', 1, 'docs'), $scalarHandler, new NoAuthorization());
$apiDecider->addApi(new EndpointIdentifier('GET', 1, 'redoc'), $redocHandler, new NoAuthorization());
```

The constructor of both is `(string $specUrl, string $title = 'API documentation', ?string $scriptUrl = null, ?string $scriptIntegrity = null)`. [The example](/examples/openapi-snapshot) shows both pages for one spec.

## Assets

By default the page loads the viewer from jsDelivr, a pinned version with a [subresource integrity](https://developer.mozilla.org/docs/Web/Security/Subresource_Integrity) hash, so a changed file on the CDN is refused by the browser:

| Handler | Default script |
| --- | --- |
| `ScalarHandler` | `@scalar/api-reference@1.88.1`, `ScalarHandler::SCRIPT_URL` |
| `RedocHandler` | `redoc@3.4.1`, `RedocHandler::SCRIPT_URL` |

To host the file yourself, for example when the API runs on a network without internet, copy the script from the npm package (`dist/browser/standalone.js` of `@scalar/api-reference`, `bundles/redoc.standalone.js` of `redoc`) to your web root and pass its address:

```yaml
api:
	openapi:
		ui:
			type: redoc
			spec: /api/v1/openapi
			version: 1
			scriptUrl: /assets/redoc.standalone.js
```

`RedocHandler` loads its script as a module (`type="module"`), because the Redoc 3 bundle does not run as a classic script. A `scriptUrl` of your own gets no `integrity` attribute unless you set `scriptIntegrity` too. Create the value with `openssl dgst -sha384 -binary FILE | openssl base64 -A` and write it as `sha384-` plus the result.

If your site sends a `Content-Security-Policy`, allow the script host in `script-src` and the address of the spec in `connect-src`. The viewers also write inline styles, so they may need `style-src 'unsafe-inline'`.

## FAQ

### Why does the page stay blank?

The browser could not load the script or the spec. Open the developer tools: a blocked script means a Content Security Policy or a wrong `scriptUrl`, a failed spec request means a wrong `spec` address or an endpoint that needs a token.

### Can the page and the spec be on different hosts?

Yes, give `spec` as a full URL. The spec host must then allow the page with [CORS](/guide/cors).

### Does the page show my own theme?

Not through the handler. Both viewers have options for it: extend the handler and override `body()` to pass them, or serve your own HTML file. The handler escapes every value it writes into the page, so keep that when you extend it.

### Does it replace the web console?

No. The viewers show the contract and can send test requests. [The console](/guide/console) is a Nette form built from your handlers and calls the endpoint with cURL from the server.
