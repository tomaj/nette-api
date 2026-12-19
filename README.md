<h1>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/public/logo-dark.svg">
    <img alt="" src="docs/public/logo.svg" width="48" height="48" align="absmiddle">
  </picture>
  Nette API
</h1>

> **Documentation: [tomaj.github.io/nette-api](https://tomaj.github.io/nette-api/)** (English, [slovensky](https://tomaj.github.io/nette-api/sk/))

[![PHPunit](https://github.com/tomaj/nette-api/actions/workflows/phpunit.yml/badge.svg)](https://github.com/tomaj/nette-api/actions/workflows/phpunit.yml)
[![Examples](https://github.com/tomaj/nette-api/actions/workflows/examples.yml/badge.svg)](https://github.com/tomaj/nette-api/actions/workflows/examples.yml)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/tomaj/nette-api/badge)](https://scorecard.dev/viewer/?uri=github.com/tomaj/nette-api)
[![Latest Stable Version](https://img.shields.io/packagist/v/tomaj/nette-api.svg)](https://packagist.org/packages/tomaj/nette-api)

Robust REST APIs inside your Nette application. Nette API adds a complete API layer to Nette, wired through Nette DI with one handler class per endpoint. You register endpoints and write handlers with your business logic; the library takes care of routing, typed and validated params, authorization, rate limits, output checks, error responses, logging, OpenAPI and a web console for trying the API.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/public/diagrams/architecture-1-dark.svg">
  <img alt="A request goes through ApiDecider, the rate limit, authorization and param error reporting to the handler; the output is checked and logged, and the response goes back to the client; 429, 401 and 400 errors go back to the client too, and an unknown URL becomes a 404 from DefaultHandler, which is logged" src="docs/public/diagrams/architecture-1-light.svg">
</picture>

## Installation

Nette API 3.x needs PHP 8.3 or newer. 4.0, in development on `master`, needs PHP 8.4 or newer, see [UPGRADE-4.0.md](UPGRADE-4.0.md).

```bash
composer require tomaj/nette-api
```

## Quick start

Route `/api` to the library presenter:

```php
$router->addRoute('/api/v<version>/<package>[/<apiAction>][/<params>]', 'Api:Api:default');
```

Register the services and your endpoints in NEON:

```neon
application:
    mapping:
        Api: Tomaj\NetteApi\Presenters\*Presenter

services:
    - Tomaj\NetteApi\Presenters\ApiPresenter
    apiOutputConfigurator: Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator
    apiErrorHandler: Tomaj\NetteApi\Error\DefaultErrorHandler
    - App\Api\HelloHandler
    apiDecider:
        factory: Tomaj\NetteApi\ApiDecider
        setup:
            - addApi(Tomaj\NetteApi\EndpointIdentifier('GET', 1, 'hello'), App\Api\HelloHandler, Tomaj\NetteApi\Authorization\NoAuthorization())
```

For new projects we recommend [RFC 9457 Problem Details](https://tomaj.github.io/nette-api/guide/problem-details) errors: register `Tomaj\NetteApi\Error\ProblemDetailsErrorHandler` as `apiErrorHandler`. `DefaultErrorHandler` stays the default, so existing clients that read `message` keep working.

Write the handler. There are two equal ways to declare its input; pick the one that fits the endpoint, and mix them freely in one API.

With a list of params, the handler gets an array:

```php
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class HelloHandler extends BaseHandler
{
    public function params(): array
    {
        return [
            (new GetInputParam('name'))->setDefault('world'),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['message' => 'Hello ' . $params['name'] . '!']);
    }
}
```

With a typed DTO (since 4.0), the handler gets a validated object:

```php
use Tomaj\NetteApi\Handlers\TypedHandler;
use Tomaj\NetteApi\Input\Query;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final readonly class HelloInput
{
    public function __construct(
        #[Query]
        public string $name = 'world',
    ) {
    }
}

final class HelloHandler extends TypedHandler
{
    public function handleDto(HelloInput $input): ResponseInterface
    {
        return new JsonApiResponse(200, ['message' => 'Hello ' . $input->name . '!']);
    }
}
```

Both go through the same validation pipeline, OpenAPI and web console; a typed DTO converts values more strictly than `params()`. See [Handlers](https://tomaj.github.io/nette-api/guide/handlers) and [Typed input (DTO)](https://tomaj.github.io/nette-api/guide/typed-input).

```bash
curl http://localhost:8000/api/v1/hello?name=Nette
# {"message":"Hello Nette!"}
```

The [getting started guide](https://tomaj.github.io/nette-api/guide/getting-started) explains every line.

Since 4.0 you can use the [DI extension](https://tomaj.github.io/nette-api/guide/di-extension) instead of the `services:` above:

```neon
extensions:
    api: Tomaj\NetteApi\DI\NetteApiExtension

api:
    endpoints:
        - {method: GET, version: 1, package: hello, handler: App\Api\HelloHandler}
```

Or put `#[Get(1, 'hello')]` on the handler class and let the extension find it with `api: discovery: paths: [%appDir%/Api]`, see [attribute endpoints](https://tomaj.github.io/nette-api/guide/attributes).

## What is in the documentation

| Topic | Page |
| --- | --- |
| How a request is processed | [Architecture](https://tomaj.github.io/nette-api/guide/architecture) |
| What each layer does: ApiDecider, presenter, authorization, params, handler, outputs | [Layers](https://tomaj.github.io/nette-api/guide/layers), [ApiDecider](https://tomaj.github.io/nette-api/guide/api-decider), [ApiPresenter pipeline](https://tomaj.github.io/nette-api/guide/presenter) |
| Handlers, params, typed input DTOs and outputs | [Handlers](https://tomaj.github.io/nette-api/guide/handlers), [Params](https://tomaj.github.io/nette-api/guide/params), [Typed input (DTO)](https://tomaj.github.io/nette-api/guide/typed-input), [Outputs](https://tomaj.github.io/nette-api/guide/outputs) |
| Bearer tokens, API keys, HTTP Basic, IP restrictions | [Authorization](https://tomaj.github.io/nette-api/guide/authorization) |
| Endpoint deprecation and sunset (4.0) | [Deprecation](https://tomaj.github.io/nette-api/guide/deprecation) |
| Roles and ACL of Nette Security on endpoints, `401` and `403` (4.0) | [Roles and ACL](https://tomaj.github.io/nette-api/guide/nette-security) |
| Rate limits, idempotency keys, CORS, logging, errors | [Rate limiting](https://tomaj.github.io/nette-api/guide/rate-limit), [Idempotency keys](https://tomaj.github.io/nette-api/guide/idempotency), [CORS](https://tomaj.github.io/nette-api/guide/cors), [Logging](https://tomaj.github.io/nette-api/guide/logging), [Error handling](https://tomaj.github.io/nette-api/guide/errors) |
| OpenAPI, web console, `{apiLink}` | [OpenAPI](https://tomaj.github.io/nette-api/guide/openapi), [Web console](https://tomaj.github.io/nette-api/guide/console), [Links and versions](https://tomaj.github.io/nette-api/guide/links) |
| Export the OpenAPI spec, fail CI when it changes, Scalar and Redoc pages, TypeScript and PHP clients (4.0) | [OpenAPI export and CI check](https://tomaj.github.io/nette-api/guide/openapi-export), [API docs UI](https://tomaj.github.io/nette-api/guide/api-docs-ui), [Generating clients](https://tomaj.github.io/nette-api/guide/client-generation) |
| One `api:` neon section instead of services (4.0) | [DI extension](https://tomaj.github.io/nette-api/guide/di-extension) |
| Test endpoints with PHPUnit without a web server (4.0) | [Testing your API](https://tomaj.github.io/nette-api/guide/testing) |
| Offset and cursor pagination with signed cursors and a `Link` header (4.0) | [Pagination](https://tomaj.github.io/nette-api/guide/pagination) |
| `ETag`, `304 Not Modified`, `412` optimistic locking and `Cache-Control` (4.0) | [Caching](https://tomaj.github.io/nette-api/guide/caching) |
| PSR-15 middlewares: global, per version, per endpoint (4.0) | [Middlewares (PSR-15)](https://tomaj.github.io/nette-api/guide/middlewares), [Contributte integration](https://tomaj.github.io/nette-api/guide/contributte) |
| `#[Get(1, 'users')]` on the handler class (4.0) | [Attribute endpoints](https://tomaj.github.io/nette-api/guide/attributes) |
| Request IDs, Prometheus metrics and OpenTelemetry traces; both packages are optional (4.0) | [Request IDs, metrics and tracing](https://tomaj.github.io/nette-api/guide/observability) |
| The Tracy panel of an API request; `tracy/tracy` is optional (4.0) | [Debugging with Tracy](https://tomaj.github.io/nette-api/guide/tracy-panel) |
| Every class | [Reference](https://tomaj.github.io/nette-api/api/reference) |

## Security notes

* **CORS:** `setCorsHeader('auto')` reflects any site from the `Referer` header and allows credentials. Use `setCorsAllowedOrigins([...])` (since 3.6.0) or one fixed origin. 4.0 renames it to `'reflect-unsafe'` (`'auto'` throws) and sends no CORS headers until you configure them, and adds `setCorsOriginValidator()` for origins not known in advance. See [CORS](https://tomaj.github.io/nette-api/guide/cors).
* **Logs:** in 3.x request headers reach `ApiLoggerInterface` as they arrived, unless you call `setMaskedLogHeaders()` on `ApiPresenter` (since 3.6.0). 4.0 masks `Authorization`, `Cookie`, `X-Api-Key`, headers like `X-Auth-Token`, query parameters like `api_key` and the names of your API key authorizations by default, as `***`, a partial value, a hash or nothing. See [Logging](https://tomaj.github.io/nette-api/guide/logging#masking).
* **Tokens and passwords:** `BasicAuthentication` and `StaticTokenRepository` compare with `hash_equals()` (since 3.6.0). See [Authorization](https://tomaj.github.io/nette-api/guide/authorization).

## Examples

Twenty-five runnable projects in [`examples/`](examples/), each with an `e2e.sh` test that CI runs against the current code:
[hello world](examples/hello-world), [params and validation](examples/params-validation), [authorization and rate limit](examples/auth), [CORS](examples/cors), [OpenAPI and console](examples/openapi-console), [logging and errors](examples/logging-errors), [Problem Details](examples/problem-details), [DI extension](examples/di-extension), [attribute endpoints](examples/attributes), [OpenAPI snapshot](examples/openapi-snapshot), [client generation](examples/client-generation), [custom authorization](examples/custom-authorization), [JSON and raw body](examples/json-body), [file upload](examples/file-upload), [typed input DTOs](examples/typed-input), [pagination](examples/pagination), [ETag](examples/etag), [API versions](examples/versions), [rate limit](examples/rate-limit), [idempotency](examples/idempotency), [testing](examples/testing), [PSR-15 middlewares](examples/psr15-middlewares), [Nette Security roles and ACL](examples/nette-security-acl), [endpoint deprecation](examples/deprecation), [Tracy panel](examples/tracy-panel), [request IDs, metrics and tracing](examples/observability).

## Upgrading

See [UPGRADE.md](UPGRADE.md) and [CHANGELOG.md](CHANGELOG.md). Documentation for 2.x is the [README of 2.13.0](https://github.com/tomaj/nette-api/tree/2.13.0).

## Testing

`Tomaj\NetteApi\Testing\ApiTester` tests your endpoints with PHPUnit without a web server, see [the testing example](examples/testing):

```php
$this->api()->get('/api/v1/articles?id=1')->withToken('test-token')->send()->assertOk()->assertJsonPath('id', 1);
```

The tests of the library itself:

```bash
composer install
vendor/bin/phpunit
```

Coverage is opt-in: `composer coverage` (needs Xdebug).

## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md). The documentation lives in [`docs/`](docs/).

## Security

To report a security vulnerability, follow [SECURITY.md](SECURITY.md). It describes the supported versions and the private reporting route. Do not open a public issue for it.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
