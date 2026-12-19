---
title: Testing your API
description: 'Test Nette API endpoints with PHPUnit without a web server: ApiTester and the ApiTesting trait, request helpers, asUser(), assertions for status, JSON, headers, problem details, validation errors, rate limits and OpenAPI, and fakes for tokens, rate limit storage and the clock.'
---

# Testing your API

Since 4.0.0, `ApiTester` sends a request through the same pipeline as a web request (router, CORS, authorization, rate limit, params, handler, output check, error handler) inside the PHPUnit process. No web server is needed.

<Diagram name="examples-testing-1" alt="A test builds a request, ApiTester turns it into an HTTP request for the router and ApiPresenter, and the answer is a TestResponse with assertions; tests.neon puts in fake tokens, clock and storage" />

PHPUnit is not installed with the library:

```bash
composer require --dev phpunit/phpunit
```

## The first test

```php
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Testing\ApiTesting;

final class UsersTest extends TestCase
{
    use ApiTesting;

    protected function createApi(): Nette\DI\Container
    {
        return App\Bootstrap::boot()->createContainer();
    }

    public function testDetail(): void
    {
        $this->api()->get('/api/v1/users/5')
            ->withToken('secret')
            ->withHeader('Accept-Language', 'sk')
            ->withQuery(['expand' => 'roles'])
            ->send()
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=utf-8')
            ->assertJsonPath('id', 5)
            ->assertJsonMatchesSchema(App\Api\UserHandler::class)
            ->assertMatchesOpenApi();
    }
}
```

`createApi()` returns your DI container, an `ApiDecider`, or an `ApiTester` you built. `$this->api()` creates the tester once per test.

The container needs a router and the `Api: Tomaj\NetteApi\Presenters\*Presenter` mapping, which your application already has. The tester replaces the `http.request` service of this container, so create a new container for each test.

### Without a container

```php
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Testing\ApiTester;

$decider = new ApiDecider(new Nette\DI\Container());
$decider->addApi(new EndpointIdentifier('GET', 1, 'users'), new UsersHandler(), $authorization);

$response = ApiTester::fromApiDecider($decider)->get('/v1/users')->send();
```

There is no router here, so the path is `/v<version>/<package>[/<apiAction>][/<params>]`. Pass your own error handler and output configurator as the second and third argument when the defaults are not what you use. Idempotency keys of an idempotent endpoint are kept in the memory of the tester, so a repeated `send()` is answered as on a server.

## The request

`get()`, `post()`, `put()`, `patch()`, `delete()`, `options()` and `request($method, $path)` start a request. The path may carry a query. Each `with` method returns a new request, so one can be reused.

| Method | What it sends |
| --- | --- |
| `withToken($token)` | `Authorization: Bearer $token` |
| `withBasicAuth($user, $password)` | `Authorization: Basic` |
| `withHeader($name, $value)`, `withHeaders([...])` | request headers |
| `withQuery([...])` | query params |
| `withCookie($name, $value)` | a cookie |
| `withIp($ip)` | the address of the client, `127.0.0.1` by default |
| `withJson($data)` | a JSON body |
| `withForm([...])` | a form body |
| `withBody($body, $contentType)` | a raw body |
| `withFile($field, $path)` | an uploaded file, with `post()` only; a field ending with `[]` takes several |
| `asUser($user, $roles)` | a caller, without a token |

### asUser()

`asUser()` stands in for the authorization of the endpoint, for tests that are about something else. Pass an id, with roles if you need them, or an `IIdentity`. [Role and ACL rules](/guide/nette-security) are still checked, and a rate limit keyed by identity counts this caller. An endpoint without authorization stays as it is.

## Assertions

Every assertion returns the response, so they chain. A failed one shows the request, the status, the body and the exception behind a `500`.

| Assertion | Passes when |
| --- | --- |
| `assertStatus($code)`, `assertOk()` | the status is this one, `200` |
| `assertJson($expected)` | the body is JSON with at least these members; lists have the same items |
| `assertJsonPath('items.0.id', $value)` | the value at the path is identical |
| `assertJsonCount($count, $path)` | the list or object has this many items |
| `assertHeader($name, $value)` | the header is there, with this value when given |
| `assertProblem($status, $type, $title, $detail)` | the answer is [problem details](/guide/problem-details) |
| `assertRateLimited($retryAfter)` | `429`, with this `Retry-After` when given |
| `assertValidationError('email')` | `400` because this param was refused, also when the answer hides the details |
| `assertJsonMatchesSchema($schema)` | the body matches a JSON schema: a string, an array, a `JsonOutput`, or a class with a `SCHEMA` constant |
| `assertMatchesOpenApi()` | the status, media type and body are in the [OpenAPI spec](/guide/openapi) of the endpoint |

`status()`, `body()`, `json()`, `header($name)` and `headers()` give the values for your own assertions.

## Fakes

| Class | Instead of |
| --- | --- |
| `FakeTokenRepository` | your token repository; it also resolves the identity of a token |
| `InMemoryRateLimitStorage` | the [rate limit](/guide/rate-limit) storage, so no test sees the requests of another one |
| `FrozenClock` | the clock of the limiters; it moves with `set()` and `advance()` |

An [idempotent endpoint](/guide/idempotency) keeps its keys in the Nette cache of your application by default, so a later test that repeats an `Idempotency-Key` gets the kept response and the handler does not run. Set `api: idempotency: storage: memory` in `tests.neon`.

All are in `Tomaj\NetteApi\Testing`. With a container, put them in place of your services:

```yaml
# config/common.neon: name what a test replaces
services:
	tokens: Tomaj\NetteApi\Misc\StaticTokenRepository(%apiTokens%)
	clock: Tomaj\NetteApi\RateLimit\SystemClock
```

The tests then load a second file after it:

```yaml
# tests/tests.neon
services:
	tokens: Tomaj\NetteApi\Testing\FakeTokenRepository
	clock: Tomaj\NetteApi\Testing\FrozenClock('2026-01-01 00:00:00 UTC')
```

Then decide in the test what they answer:

```php
$tokens->add('secret', new Nette\Security\SimpleIdentity(5, ['admin']))
    ->add('office', ipRestrictions: '10.0.0.1')
    ->reject('old', 'The token expired');

$request = $this->api()->get('/api/v1/users')->withToken('secret');
$request->send()->assertOk();
$request->send()->assertRateLimited(60);   // with a limit of one request per minute
$clock->advance('1 minute');
$request->send()->assertOk();
```

## Without Tracy

Without `tracy/tracy` the library logs to PHP's `error_log`: for example an exception of a handler, or a response outside its outputs. When PHP has no `error_log` set, the command line prints these lines to stderr, and with `processIsolation` PHPUnit reports them as an error of the test. Point `error_log` at a file in your `phpunit.xml`:

```xml
<php>
    <ini name="error_log" value="phpunit-error.log"/>
</php>
```

## Differences from a web server

* Params read what the tester sends. Your own code that calls `filter_input()`, `getallheaders()` or reads `php://input` itself sees nothing of it.
* A `HEAD` response keeps its body, for a `GET` endpoint the body of `GET`, though a web server sends none.
* The response has the headers of the API response. Headers that PHP adds on its own, such as a default `Content-Type`, are not in it, and neither are headers written straight to the `http.response` service: `Access-Control-Allow-Headers` of the global CORS preflight (`enableGlobalPreflight()`, `api: cors: preflight`), Nette's `http:` headers, or those of a handler that injects `IResponse`.
* The `401` schema of the OpenAPI spec lists only some messages ([#217](https://github.com/tomaj/nette-api/issues/217)), so `assertMatchesOpenApi()` fails on a `401` with another one, for example an unknown token.

The [testing example](/examples/testing) is a complete project.
