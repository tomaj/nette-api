---
title: Generating clients (TypeScript, PHP)
description: 'Generate a TypeScript client with openapi-typescript and openapi-fetch and a PHP client with OpenAPI Generator from the OpenAPI spec of your Nette API, and call the API with them.'
---

# Generating clients (TypeScript, PHP)

::: tip Since 4.0.0
The spec for the generators comes from [`api:openapi:export`](/guide/openapi-export), new in 4.0.0. The clients themselves work with any OpenAPI 3.0 document, also one served by `OpenApiHandler` in 3.x.
:::

The exported OpenAPI document is an input for code generators. A generated client has a method or a type for every endpoint, so a change of the API that breaks a caller becomes a compile error instead of a failed request.

Export the spec once and generate from the file, so the clients follow the [committed snapshot](/guide/openapi-export#check-the-snapshot-in-ci). [The example](/examples/client-generation) does both in CI and calls a running API with each client.

## TypeScript

`openapi-typescript` writes the types of the spec and `openapi-fetch` is a small `fetch` wrapper that uses them:

```bash
npm install openapi-fetch
npm install --save-dev openapi-typescript typescript
npx openapi-typescript openapi.yaml -o generated/schema.d.ts
```

<<< @/../examples/client-generation/clients/typescript/smoke.ts{ts}

The path, the query, the body and the response are checked by the compiler against `paths` of the spec. An unknown path or a missing required field does not compile.

OpenAPI Generator has a `typescript-fetch` generator when you want classes and methods instead of types: `openapi-generator-cli generate -i openapi.yaml -g typescript-fetch -o generated`.

## PHP

OpenAPI Generator writes a Guzzle based client with a model class for every schema. It is a Java program, which the `@openapitools/openapi-generator-cli` package downloads and runs. You need Java 11 or newer:

```bash
npm install --save-dev @openapitools/openapi-generator-cli
npx openapi-generator-cli generate -i openapi.yaml -g php -o generated \
  --additional-properties=invokerPackage=BookshelfClient,composerPackageName=acme/bookshelf-client
cd generated && composer install
```

<<< @/../examples/client-generation/clients/php/smoke.php

Generate with `--additional-properties=invokerPackage=Your\\Namespace` to choose the namespace. Commit the generated client or publish it as a package, and regenerate it when the snapshot changes.

[Jane PHP](https://github.com/janephp/janephp) (`jane-php/open-api-3`) is a pure PHP alternative that needs no Java. It generates PSR-18 clients with normalizers. It is not in the example, but it reads the same document.

## Servers and authorization

The spec has the host from `api.openapi.baseUrl` as its `servers` item. Both clients above take another address at runtime (`baseUrl` of `createClient`, `Configuration::setHost()`), which the smoke tests use to call a server on localhost.

A bearer token endpoint has `security: [Bearer]` in the spec. `openapi-fetch` takes the header per call or from a middleware, the PHP client takes `Configuration::setAccessToken()`.

## Limits

::: warning One example per response
A response with two or more examples, from several `addExample()` calls on one output, produces an invalid document that validators and generators can reject, see [#212](https://github.com/tomaj/nette-api/issues/212). The example API uses one example per response, and so should an API whose clients you generate until that is fixed.
:::

The generated client knows what the spec says. A query param of type `InputType::INTEGER` is a `string` in the document today, so the clients take it as a string.

## FAQ

### Do I need Node.js for the PHP client?

Only to run the generator through npm. You can also download the JAR from [OpenAPI Generator](https://openapi-generator.tech/docs/installation) or use its Docker image.

### Which generator should I choose?

| For | Use |
| --- | --- |
| A browser or Node frontend with fetch | `openapi-typescript` and `openapi-fetch`: no generated code at runtime, only types |
| Classes and methods in TypeScript | OpenAPI Generator `typescript-fetch` |
| A PHP client without Java | Jane PHP |
| A PHP client with the most options | OpenAPI Generator `php` |

### How do I keep the client in step with the API?

Regenerate it in CI from the committed `openapi.yaml`, and let the [snapshot check](/guide/openapi-export#check-the-snapshot-in-ci) fail the build when the API changed without the snapshot.
