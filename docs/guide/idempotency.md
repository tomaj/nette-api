---
title: Idempotency keys
description: 'Make a retried POST or PATCH safe in Nette API: the Idempotency-Key header, #[Idempotent] and neon keys, the first response sent again with Idempotent-Replayed, 409 and 422, storage in the Nette cache or atomically in Redis, and the OpenAPI output.'
---

# Idempotency keys

A client that sent a `POST` and got no answer (a timeout, a lost connection) cannot tell whether the order was created. Since 4.0.0 it can send the request again with the same `Idempotency-Key` header: the handler runs once and the repeated request gets the first response ([#201](https://github.com/tomaj/nette-api/issues/201)). The feature is off until you turn it on for an endpoint.

| Part | Built-in | Interface |
| --- | --- | --- |
| Storage | `cache` (Nette cache), `memory`, `redis` | `IdempotencyStorageInterface` |
| Redis client | ext-redis (`\Redis`, `\RedisCluster`), Predis | `RedisClientInterface` of the [rate limit](/guide/rate-limit) |
| `409` and `422` | the format of `api: errors` | `IdempotencyErrorHandlerInterface` |
| OpenAPI | the header, `409`, `422`, `Idempotent-Replayed` | `IdempotencyResponseBuilderInterface` |

## Quick start

```yaml
extensions:
	api: Tomaj\NetteApi\DI\NetteApiExtension

services:
	- Tomaj\NetteApi\Misc\StaticTokenRepository([my-token: '*'])   # your TokenRepositoryInterface, for the authorization below

api:
	endpoints:
		- {method: POST, version: 1, package: orders, handler: App\Api\OrderCreateHandler, authorization: Tomaj\NetteApi\Authorization\BearerTokenAuthorization, idempotency: true}
```

The responses are kept in the Nette cache for 24 hours, so nothing else is needed. The handler stays as it is:

```bash
curl -i -X POST -H "Authorization: Bearer my-token" -H "Idempotency-Key: 6f1c2a9e-7d43-4b0a-9a51-0c3b1d2e4f5a" \
    -d '{"item":"book"}' https://api.example.com/api/v1/orders
# HTTP/1.1 201 Created
# {"id":1,"item":"book"}

# the same command again
# HTTP/1.1 201 Created
# Idempotent-Replayed: true
# {"id":1,"item":"book"}
```

## What the client gets

| Request | Response |
| --- | --- |
| the first one with a key | the handler runs; its response is kept for `ttl`, unless it is a `5xx` |
| the same key and the same request again | the kept status, headers and body, plus `Idempotent-Replayed: true`; the handler does not run |
| the same key while the first request still runs | `409` |
| the same key with a different request | `422` |
| no header | the handler runs as on any endpoint; with `required: true` it is `400` |
| an empty key, or one longer than 255 bytes | `400` |

The key is the client's: a value it makes once per operation, for example a UUID, and sends with every attempt. It is used as sent, so `Abc` and `abc` are two keys.

## Turning it on

An endpoint in neon takes `idempotency: true`, `false` or its own options:

```yaml
api:
	authorizations:
		token: Tomaj\NetteApi\Authorization\BearerTokenAuthorization

	defaults:
		authorization: token

	endpoints:
		# the header is optional, the response is kept for api.idempotency.ttl
		- {method: POST, version: 1, package: orders, handler: App\Api\OrderCreateHandler, idempotency: true}
		# a request without the header gets 400, the response is kept for one hour
		- {method: POST, version: 1, package: payments, handler: App\Api\PaymentCreateHandler, idempotency: {ttl: 1 hour, required: true}}
		# no idempotency: the header is ignored
		- {method: POST, version: 1, package: notes, handler: App\Api\NoteCreateHandler}
```

On an [attribute endpoint](/guide/attributes) it is `#[Idempotent]` on the handler class:

```php
use Tomaj\NetteApi\Attribute\Idempotent;
use Tomaj\NetteApi\Attribute\Post;

#[Post(1, 'payments')]
#[Idempotent(ttl: '1 hour', required: true)]
final class PaymentCreateHandler extends BaseHandler
```

```php
#[Idempotent]                                    // the header is optional, kept for api.idempotency.ttl
#[Idempotent(ttl: '1 hour', required: true)]     // its own options
#[Idempotent(false)]                             // off, also when api.defaults.idempotency is on
```

`#[Idempotent]` applies to every route of its class. A class that also has a `#[Get]` route fails the compilation, keep that route in another handler.

To turn it on for the whole API, set the default. It applies to the endpoints of the methods in `api.idempotency.methods`, the others stay as they are. An endpoint with an authorization needs one that tells who calls. Endpoints without an authorization are included too, and all their clients share the keys: read the warning about public endpoints in [Whose key it is](#whose-key-it-is), and set `idempotency: false` on a public endpoint whose response is private:

```yaml
api:
	defaults:
		idempotency: true

	endpoints:
		# POST and PATCH endpoints are idempotent now; this one is not
		- {method: POST, version: 1, package: search, handler: App\Api\SearchHandler, idempotency: false}
```

### The options

```yaml
api:
	idempotency:
		storage: cache          # the default
		# storage: memory
		# storage: redis
		# redis: @redis         # needs storage: redis; \Redis, \RedisCluster, Predis\ClientInterface or a RedisClientInterface
		# prefix: 'myapp:idempotency:'
		ttl: 24 hours           # how long a response is kept
		lockTtl: 5 minutes      # how long a request that never finished holds its key
		required: false         # true: a request without the header gets 400
		methods: [POST, PATCH]  # the methods an endpoint may be idempotent with
```

| Option | Default | Meaning |
| --- | --- | --- |
| `storage` | `cache` | `cache`, `memory`, `redis`, `@service` or a class with `IdempotencyStorageInterface`, see [Storages](#storages) |
| `redis`, `prefix` | none, `nette-api:idempotency:` | the Redis client and the prefix of its keys, only with `storage: redis` |
| `ttl` | `24 hours` | how long a response is sent again; seconds or a text like `30 minutes`, `7 days`. An endpoint can have its own |
| `lockTtl` | `5 minutes` | how long the key of a request that never finished (a killed process) is held. Set it longer than your slowest request, see [When the first request never finishes](#when-the-first-request-never-finishes) |
| `required` | `false` | whether a request without the header gets `400`. An endpoint can have its own |
| `methods` | `[POST, PATCH]` | the list replaces the default one. `PUT` and `DELETE` can be added; `GET`, `HEAD` and `OPTIONS` are safe to repeat and are refused |

## Whose key it is

A key is kept under the caller, the method, the path and the key itself. The caller is the identity of the authorization (`AuthorizationIdentityInterface`, for example the token of `BearerTokenAuthorization`), the one the [rate limit](/guide/rate-limit#before-and-after-authorization) counts by. So:

- two callers who send the same key each get their own response, never the response of the other and never a `422` because of the other's request,
- the same key on another endpoint, or with `PATCH` instead of `POST`, is another key.

[Role and ACL rules](/guide/nette-security) on the endpoint do not change whose key it is: the caller is the identity of the authorization the rules are added to, and a caller that a rule refuses with `403` takes no key.

An idempotent endpoint whose authorization is a known class without `AuthorizationIdentityInterface` fails the container compilation: the kept response of one caller could not be told from the response of another. When the class is not known at compile time (a service typed by an interface) and gives no identity, the request is answered with `500` and the handler does not run.

::: warning Identities must not repeat
The identity is all that separates two callers. An authorization that returns the same identity for two users, for example a user id that repeats in every tenant, lets one of them read the kept response of the other. Return a value that is unique in the whole application, for example `tenant:user`.
:::

::: warning A new token is another caller
The built-in token authorizations (`BearerTokenAuthorization` and the API key ones) return the token as the identity. A client that gets a new token (a refresh, a rotated key) and then repeats a request is another caller: its key is not found and the handler runs again. Where a retry must survive a new token, use an authorization whose `getIdentity()` returns a stable id of the user.
:::

::: warning Public endpoints
An endpoint without an authorization (`authorization: false`, `NoAuthorization`) has no caller, so all its clients share the keys: whoever sends a key gets the response kept under it. Use keys that cannot be guessed (a UUID) and do not turn idempotency on for a public endpoint whose response is private.
:::

## What is the same request

With the key the library keeps a hash of what the client sent: the query string, the media type, the body, the form fields and the uploaded files (the field, the file name and the content). A repetition with another hash is answered with `422` and the kept response stays as it was. Headers and cookies are not part of it, so a retry with a new trace id is still the same request. The `Authorization` header is not part of the hash either, but it decides who the caller is: a retry with another token is a request of [another caller](#whose-key-it-is).

Only the hash is kept, not the request.

## What is kept

The status, the headers and the body of the first response, as they were sent. A repetition gets them with `Idempotent-Replayed: true` added.

| Response | Kept |
| --- | --- |
| `2xx`, `3xx` and `4xx` of the handler | yes, a `404` or a `422` of the handler is sent again like a success |
| `5xx`, or an exception of the handler | no, the key is free and the retry runs the handler again |
| a request refused before the handler: `400` of invalid input, `401`, `403`, `410` of an endpoint [after its sunset date](/guide/deprecation#_410-gone-after-the-sunset-date), `415`, `429` | no, the request takes no key; the client corrects it and sends it with the same key |
| `Set-Cookie` headers | no, the rest of the response is kept without them |

A repeated request goes through the rate limit, the authorization and the input validation like any other, and it is [logged](/guide/logging). Only the handler and the output check are skipped.

The whole body of a response is read into memory to be kept. Do not turn idempotency on for an endpoint that streams a large file.

## Storages

| Storage | Atomic | Use |
| --- | --- | --- |
| `cache` | yes on one server, a file lock; no between servers | one server; uses the Nette cache storage of the application |
| `memory` | yes, within one process | tests and long-running workers; with PHP-FPM each request starts empty, so nothing is ever sent again |
| `redis` | yes, one Lua script per step | more servers |

::: warning Nette cache is atomic only on one server
Nette cache cannot write a value only when it is missing, so `NetteCacheIdempotencyStorage` reads and writes a key in two steps under a file lock. On one server parallel requests wait for each other and exactly one runs the handler. Two servers that share one cache (Memcached, a network disk) do not share the lock files, so two requests that arrive at the same moment on two servers can both run the handler. Use `redis` there. The lock files are in `%tempDir%/nette-api-idempotency` (64 files shared by all keys).
:::

The `cache` storage keeps the responses and the held keys in the Nette cache of the application. Clearing that cache, for example deleting `temp/cache` in a deploy, forgets all of them, and a request repeated after it runs the handler again. Use `redis` when retries must survive a deploy.

Redis takes the same clients as the rate limit. Install `ext-redis` or `predis/predis` and register the client as a service:

```yaml
services:
	redis:
		factory: Redis
		setup:
			- connect('127.0.0.1', 6379, 1.0, null, 0, 1.0)   # 1 second to connect, 1 second to read
		autowired: false

api:
	idempotency:
		storage: redis
		redis: @redis
	# the rate limit can use the same client
	rateLimiting:
		storage: redis
		redis: @redis
```

The storage is created on the first request that has an `Idempotency-Key` header, so endpoints without idempotency and requests without the header never connect to Redis.

### A custom storage

Implement `Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface`, for example over your database:

```php
interface IdempotencyStorageInterface
{
    // null when the key was free and the request holds it now, otherwise what is kept under it;
    // of two requests with the same key at the same moment only one may get null
    public function acquire(string $key, string $fingerprint, string $token, int $lockTtl): ?IdempotencyRecord;

    // keeps the response for $ttl seconds, only when $token still holds the key
    public function save(string $key, string $token, StoredResponse $response, int $ttl): void;

    // frees the key, only when $token holds it
    public function release(string $key, string $token): void;
}
```

Name it in `api.idempotency.storage` (a class or `@service`). When the key is left out and the container has one service of the interface, that service is used.

### When the storage fails

Unlike the [rate limit](/guide/rate-limit#when-the-storage-fails), idempotency fails closed. When the storage cannot be reached (Redis is down, the cache directory is read only), a request with a key is answered with `500` through the error handler and the handler does not run: without the storage a retry would run it twice. A cache storage that does not keep what is written to it (a full disk, `DevNullStorage`) counts as one that cannot be reached: every write is read back. Requests without the header are not affected. When the storage fails after the handler ran, the client still gets the response, a warning goes to the Tracy log, or to PHP's `error_log` without `tracy/tracy`, and the key stays held until `lockTtl` passes.

### When the first request never finishes

The first request holds its key while it runs. A process that is killed in the middle never frees it, so the key is freed after `lockTtl` (5 minutes by default); until then a repetition gets `409`. Set `lockTtl` longer than the slowest request of your idempotent endpoints: a request that runs longer than its lock lets its repetition run the handler too, and its own response is then not kept.

## Errors

`409`, `422` and the `400` of a missing or invalid key are sent by the [error handler](/guide/errors), in the format of `api: errors`:

```json
{"status": "error", "message": "A request with this Idempotency-Key is still being processed."}
{"status": "error", "message": "This Idempotency-Key was already used with a different request."}
{"status": "error", "message": "wrong input", "detail": {"Idempotency-Key": ["The Idempotency-Key header is required."]}}
```

With [Problem Details](/guide/problem-details) the types are `idempotency-conflict` (`409`) and `idempotency-key-reused` (`422`); the `400` is the `validation-error` problem.

The `400` goes through `ErrorHandlerInterface::handleInputParams()`. `409` and `422` have their own interface, so `ErrorHandlerInterface` did not change. Your own error handler answers them when it implements it too; without it they are sent in the default format above:

```php
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Error\IdempotencyErrorHandlerInterface;

final class MyErrorHandler implements ErrorHandlerInterface, IdempotencyErrorHandlerInterface
{
    public function handleIdempotencyConflict(): ResponseInterface
    {
        return new JsonApiResponse(409, ['error' => 'still running']);
    }

    public function handleIdempotencyMismatch(): ResponseInterface
    {
        return new JsonApiResponse(422, ['error' => 'the key was used with another request']);
    }

    // ... the methods of ErrorHandlerInterface
}
```

## OpenAPI

The [OpenAPI document](/guide/openapi) of an idempotent endpoint gets:

- the `Idempotency-Key` header parameter, `required` when the endpoint requires it,
- the `409` and `422` responses, and `400` when the handler has no params of its own,
- the `Idempotent-Replayed` header on the responses the handler declares in `outputs()` with a code below `500`.

Endpoints without idempotency are not changed. A handler that declares its own `409` or `422` output keeps it, the two are listed together. An own `ResponseBuilderInterface` adds them by implementing `Tomaj\NetteApi\OpenApi\IdempotencyResponseBuilderInterface` too; without it the header parameter is still added.

## Without the DI extension

Pass an `IdempotencyPolicy` as the last argument of `addApi()` and register a storage as a service, the presenter takes it from the container:

```yaml
services:
	- Tomaj\NetteApi\Idempotency\Storage\NetteCacheIdempotencyStorage(lockDirectory: %tempDir%/nette-api-idempotency)

	apiDecider:
		factory: Tomaj\NetteApi\ApiDecider
		setup:
			- addApi(Tomaj\NetteApi\EndpointIdentifier('POST', 1, 'orders'), App\Api\OrderCreateHandler, @bearer, idempotency: Tomaj\NetteApi\Idempotency\IdempotencyPolicy(ttl: '24 hours', required: false, lockTtl: '5 minutes'))
```

`ApiPresenter::setIdempotencyStorage()` sets the storage directly, also as a closure that creates it on the first request with a key. Here nothing checks the method or the authorization of the endpoint for you: use it with `POST` and `PATCH`, and with an authorization that implements `AuthorizationIdentityInterface`.

## FAQ

### Which methods can be idempotent?

`POST` and `PATCH` by default. `PUT` and `DELETE` are idempotent by their definition, but you can add them to `api.idempotency.methods` when your handlers have side effects that must not repeat, for example an e-mail. `GET`, `HEAD` and `OPTIONS` cannot.

### What should the client send as the key?

A random value made once per operation, for example a UUID v4, at most 255 bytes. The same value goes with every retry of that operation and never with another one.

### Does a repeated request count in the rate limit?

Yes. It is a request like any other until the handler would run: the rate limit counts it, the authorization checks it and the log has it, with the kept status.

### Why did the retry of a failed request run the handler again?

A `5xx` and an exception are not kept, so the client can retry until the request succeeds. A `4xx` of the handler is kept: the same request would get the same answer.

### Can the handler tell that the request is a repetition?

No, a repetition does not reach it. That is the point: the handler does not need to know about the header.

### How long should `ttl` be?

As long as your clients may retry. The default of 24 hours covers a client that retries for a day; a shorter `ttl` keeps less in the storage.

### Does it work from a browser on another origin?

The browser first asks in a preflight request whether it may send the `Idempotency-Key` header. The default [preflight](/guide/cors#preflight-requests) answer allows only `Authorization` and `X-Requested-With`, so list the header in `api: cors: preflight:`, for example `preflight: {Access-Control-Allow-Headers: [Content-Type, Authorization, Idempotency-Key]}`. A script can read `Idempotent-Replayed` only from a response that has `Access-Control-Expose-Headers: Idempotent-Replayed`. The library does not send that header, add it in a [middleware](/guide/middlewares).

### Is the response kept when the client disconnects?

Yes. The response is kept when the handler returns, before it is sent, so a client that lost the connection gets it with the retry.

### How does it work with `If-Match` and ETags?

The key is answered before the handler compares the versions. A `PATCH` with `If-Match` that went through is answered again with its first response and the `ETag`, `Last-Modified` and `Cache-Control` it had, not with `412`, also when the resource has changed since. The headers of a request are not part of [the same request](#what-is-the-same-request), so `If-Match` is not either.

A `412` of [`preconditionFailed()`](/guide/caching#_412-and-optimistic-locking) is a `4xx` of the handler and is kept. After it, read the resource again and send the change with the new `If-Match` and a new key; with the old key you get the kept `412` again.

`304` is an answer to `GET` and `HEAD`, which cannot be idempotent.
