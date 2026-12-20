---
title: Examples
description: 'Twenty-six runnable Nette API projects tested in CI: params, typed input, JSON body, uploads, pagination, ETag, authorization, roles and ACL, rate limit, idempotency, CORS, versions, OpenAPI, logging, testing, DI extension, attribute endpoints, OpenAPI snapshot, client generation, PSR-15 middlewares, endpoint deprecation, Tracy panel, request IDs, metrics and tracing.'
---

# Examples

Each example is a small Nette application in [`examples/`](https://github.com/tomaj/nette-api/tree/master/examples). Its `e2e.sh` starts the PHP built-in server and checks every response with curl; CI runs all of them against the current code of the library.

```bash
git clone https://github.com/tomaj/nette-api.git
cd nette-api/examples/hello-world
composer install
./e2e.sh
```

## Library version

Eight examples require `tomaj/nette-api` `^3.6` and PHP 8.3 or newer, so `composer install` gets the latest 3.x release; some of them use features added in 3.6.0. Eighteen examples need 4.0, which is not released yet: [Typed input](/examples/typed-input), [OpenAPI snapshot](/examples/openapi-snapshot), [Client generation](/examples/client-generation), [Authorization and rate limit](/examples/auth), [Logging and errors](/examples/logging-errors), [Problem Details](/examples/problem-details), [DI extension](/examples/di-extension), [Attribute endpoints](/examples/attributes), [Rate limit](/examples/rate-limit), [Idempotency](/examples/idempotency), [ETag](/examples/etag), [PSR-15 middlewares](/examples/psr15-middlewares), [Nette Security roles and ACL](/examples/nette-security-acl), [Deprecation](/examples/deprecation), [Pagination](/examples/pagination), [Testing](/examples/testing), [Tracy panel](/examples/tracy-panel) and [Request IDs, metrics and tracing](/examples/observability). They require `^4.0` and PHP 8.4 or newer, and the e2e script in CI runs them against this checkout.

To run an example against your local checkout, as CI does, use `examples/ci/example.sh hello-world` from the repository root.

<LinkCards :items="[
  { title: 'Hello world', text: 'One GET endpoint, the smallest working setup.', link: '/examples/hello-world' },
  { title: 'Params and validation', text: 'Query params, allowed values, multi values and a JSON body with a schema.', link: '/examples/params-validation' },
  { title: 'Authorization and rate limit', text: 'Bearer token, API key, HTTP Basic and 3 requests per minute (needs 4.0).', link: '/examples/auth' },
  { title: 'CORS', text: 'A fixed origin and preflight for a browser frontend.', link: '/examples/cors' },
  { title: 'OpenAPI and console', text: 'OpenAPI JSON and YAML, endpoint listing, web console, {apiLink}.', link: '/examples/openapi-console' },
  { title: 'Logging and errors', text: 'Request log with masked headers and query parameters (needs 4.0.0), own error handler, production mode.', link: '/examples/logging-errors' },
  { title: 'Problem Details', text: 'RFC 9457 errors for 400, 401, 404, 409, 429 and 500, Accept negotiation, OpenAPI schema (needs 4.0.0).', link: '/examples/problem-details' },
  { title: 'DI extension', text: 'The whole API in one api: neon section, default token, rate limit, CORS (needs 4.0.0).', link: '/examples/di-extension' },
  { title: 'Attribute endpoints', text: '#[Get], #[Post], #[Authorization] and #[RateLimit] on the handler classes, found by the DI extension (needs 4.0.0).', link: '/examples/attributes' },
  { title: 'OpenAPI snapshot', text: 'api:openapi:export --check fails when the API changes without the committed spec, Scalar and Redoc pages (needs 4.0.0).', link: '/examples/openapi-snapshot' },
  { title: 'Client generation', text: 'TypeScript and PHP clients generated from the exported spec, each calls the API (needs 4.0.0).', link: '/examples/client-generation' },
  { title: 'Custom authorization', text: 'Your own ApiAuthorizationInterface with roles, the user in the handler, token or API key.', link: '/examples/custom-authorization' },
  { title: 'JSON and raw body', text: 'A JSON body checked by a schema, and a CSV body.', link: '/examples/json-body' },
  { title: 'File upload', text: 'One file and many files, size and real type checked.', link: '/examples/file-upload' },
  { title: 'Typed input', text: 'A readonly DTO for query, path, header, JSON or form and a file (needs 4.0.0).', link: '/examples/typed-input' },
  { title: 'Pagination', text: 'Offset and cursor pages, signed cursors, data, meta and links, the Link header (needs 4.0).', link: '/examples/pagination' },
  { title: 'ETag and conditional requests', text: '304 for GET and HEAD, 412 for a stale If-Match, Cache-Control defaults (needs 4.0).', link: '/examples/etag' },
  { title: 'API versions', text: 'v1 and v2 of one endpoint, deprecation headers, OpenAPI per version.', link: '/examples/versions' },
  { title: 'Rate limit', text: 'A default per IP, a quota per API key, #[RateLimit] and an endpoint without a limit (needs 4.0).', link: '/examples/rate-limit' },
  { title: 'Idempotency', text: 'A retried POST and PATCH gets the first response, 409, 422, a required key, #[Idempotent] and two callers with one key (needs 4.0).', link: '/examples/idempotency' },
  { title: 'PSR-15 middlewares', text: 'A third-party middleware and your own, global, per API version and per endpoint (needs 4.0).', link: '/examples/psr15-middlewares' },
  { title: 'Deprecation', text: 'Deprecation, Sunset and Link headers on every response of an endpoint that ends, and 410 Gone after the sunset (needs 4.0).', link: '/examples/deprecation' },
  { title: 'Nette Security roles and ACL', text: '#[Authorize] with the roles and the ACL of nette/security, an identity from a token, 401 and 403 (needs 4.0).', link: '/examples/nette-security-acl' },
  { title: 'Tracy panel', text: 'The API panel of the Tracy Bar for a match, a refused token, wrong input and an unknown endpoint (needs 4.0).', link: '/examples/tracy-panel' },
  { title: 'Request IDs, metrics and tracing', text: 'X-Request-Id and traceparent, Prometheus metrics behind a token and OpenTelemetry spans (needs 4.0).', link: '/examples/observability' },
  { title: 'Testing', text: 'PHPUnit tests that call the endpoint through ApiTester (needs 4.0).', link: '/examples/testing' },
]" />

All examples need Composer. Their `composer.json` requires `tomaj/nette-api` `^3.6` (PHP 8.3) or, for the ones listed above, `^4.0` (PHP 8.4).

## FAQ

### Which example should I start with?

[Hello world](/examples/hello-world), then the one for the feature you need.

### Do the examples use a database?

No, data are in memory or in files, so `composer install` is the only setup.

### Can I copy an example as a starting point?

Yes, the config, the router and the bootstrap are a complete application. Read [Getting started](/guide/getting-started) for what each part does.

### How does CI test them?

`examples/ci/example.sh NAME` copies the project, points Composer at the checked out library and runs `e2e.sh`.

### Which ports do they use?

8081 to 8087, 8090 to 8098 and 8101 to 8105, one per example (logging and errors and idempotency use two), so they can run side by side.
