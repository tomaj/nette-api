---
title: OpenAPI
description: Publish an OpenAPI 3.0 document of your Nette API with OpenApiHandler - JSON or YAML, security schemes, error responses, initData and allowedEndpoints.
---

# OpenAPI

`OpenApiHandler` is a normal handler that returns an OpenAPI 3.0 document of all endpoints with the same version as its own. Register it like any endpoint.

<Diagram name="openapi-1" alt="OpenApiHandler reads params, outputs, metadata and authorization of every endpoint from ApiDecider and returns JSON or YAML" />

<<< @/../examples/openapi-console/config/common.neon{yaml}

`OpenApiHandler` needs `ApiDecider`, which in turn holds the handlers, so register it by class name in `addApi()`. It is created only when its endpoint is called.

::: tip Since 4.0.0
Write the document to a file and fail CI when it changes with [`api:openapi:export`](/guide/openapi-export), show it in a modern page with [`ScalarHandler` and `RedocHandler`](/guide/api-docs-ui), and [generate clients](/guide/client-generation) from it.
:::

## What goes into the document

| From | Into |
| --- | --- |
| `summary()`, `description()`, `tags()`, `deprecated()` | the operation |
| `params()` | `parameters`, and `requestBody` for body params such as JSON and raw input |
| `outputs()` | `responses` with JSON schemas |
| `PaginatedOutput` of [pagination](/guide/pagination) | a `200` response with the `data`, `meta` and `links` wrapper and the `Link` header |
| the authorization class | `securitySchemes` and `security`: `Bearer`, `Basic`, or `apiKey` in query, header or cookie |
| params, the authorization | `400` when there are params, `401` unless `NoAuthorization`, and `500` always |
| [role and ACL rules](/guide/nette-security) (4.0.0) | a `403` response, and the rules as the `x-acl` extension of the operation, for example `[{"role": "editor"}, {"resource": "article", "privilege": "publish"}]` |
| the [idempotency](/guide/idempotency#openapi) of the endpoint | the `Idempotency-Key` header parameter, `409`, `422`, and the `Idempotent-Replayed` header of the responses from `outputs()` |

Endpoints with your own authorization class appear without `security`. An endpoint with rules keeps the security scheme of the authorization the rules were added to. An authorization of your own that implements `AuthorizationForbiddenInterface` gets the `403` response too.

## Constructor

```php
new OpenApiHandler(
    ApiDecider $apiDecider,
    ApiLink $apiLink,
    Nette\Http\Request $request,
    array $initData = [],        // merged into the document, e.g. info.title
    array $allowedEndpoints = [], // path pattern => methods to include; empty means all
    ?SpecBuilderInterface $specBuilder = null // custom builder, see below
)
```

`?format=yaml` returns YAML when `symfony/yaml` is installed; otherwise only `json` is allowed.

## allowedEndpoints

Keys (or values in a list) are patterns matched case-insensitively against the endpoint path without version (e.g. `users/list`); values limit HTTP methods, e.g. `['users' => ['get', 'post'], 'orders/list' => 'get']`.

::: warning
A pattern matches anywhere in the path, so `users` also includes `admin/users-internal`, and `*` is not a wildcard. Use patterns that are unique enough and check the generated document when it is public. See [#211](https://github.com/tomaj/nette-api/issues/211).
:::

## Builders

The document is created by small builders in `Tomaj\NetteApi\OpenApi`, each responsible for one part:

| Class | Creates |
|---|---|
| `SpecBuilder` | whole document: info, servers, components, paths (filters APIs by version) |
| `PathBuilder` | paths and operations (summary, tags, parameters, request body, security, responses) |
| `ParameterBuilder` | query, cookie, path and header parameters; path and header come from [typed input](/guide/typed-input) |
| `RequestBodyBuilder` | JSON, raw, form and multipart request bodies |
| `ResponseBuilder` | error responses and their schemas, responses from handler outputs |
| `SecuritySchemeBuilder` | security schemes and requirements from authorizations (override `createScheme()`) |

`SchemaRegistry` (transforms JSON schemas and collects `definitions` into `components/schemas`) and `EndpointFilter` (`allowedEndpoints`) are helpers created for each generated document.

### Replacing a builder via DI

Extend the builder and register it in DI together with `PathBuilder` and `SpecBuilder`. `OpenApiHandler` gets `SpecBuilder` autowired, otherwise the default builders are used. Links are always created by the `ApiLink` of the handler.

Since 4.0 each builder has an interface (`SpecBuilderInterface`, `PathBuilderInterface`, `ParameterBuilderInterface`, `RequestBodyBuilderInterface`, `ResponseBuilderInterface`, `SecuritySchemeBuilderInterface`) and constructors accept the interface, so you can also replace a builder with your own implementation instead of extending it.

```php
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\OpenApi\ParameterBuilder;

class MyParameterBuilder extends ParameterBuilder
{
    public function build(ApiHandlerInterface $handler): array
    {
        $parameters = parent::build($handler);
        $parameters[] = ['name' => 'X-Request-Id', 'in' => 'header', 'required' => false, 'schema' => ['type' => 'string']];
        return $parameters;
    }
}
```

```neon
services:
	- MyParameterBuilder
	- Tomaj\NetteApi\OpenApi\PathBuilder
	- Tomaj\NetteApi\OpenApi\SpecBuilder
```

## FAQ

### How do I change the title "Nette API"?

Pass `initData: [info: [title: 'My API']]`. It is merged recursively over the generated document.

### Can I hide internal endpoints?

Yes, list the public ones in `allowedEndpoints` (mind [the matching rules](#allowedendpoints)), or register a second `OpenApiHandler` for a different version.

### Why are endpoints of version 2 missing?

The document covers only the version of the `OpenApiHandler` endpoint. Register one per version; see [Links and versions](/guide/links#versions).

### Can I use the document with Swagger UI?

Yes, point Swagger UI at the URL of the endpoint. The library also has its own [web console](/guide/console).

### Is the OpenAPI endpoint public?

Only if you register it with `NoAuthorization`, as the [OpenAPI example](/examples/openapi-console) does. Any [authorization](/guide/authorization) works.
