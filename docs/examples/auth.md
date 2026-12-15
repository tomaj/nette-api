---
title: 'Example: authorization and rate limit'
description: 'Runnable Nette API example: bearer token, X-API-Key header, HTTP Basic, IP restrictions that cannot be spoofed and a 3 per minute rate limit.'
---

# Example: authorization and rate limit

Four endpoints with the same handler, each protected differently.

::: tip Since 4.0.0
This example needs Nette API 4.0.0, which is not released yet: the rate limit classes and the working `BasicAuthentication` are new in 4.0.0, so `composer install` cannot resolve it yet. Run it against a checkout of `master` with `examples/ci/example.sh auth` from the repository root.
:::

<ProjectSource name="auth" :files="['config/common.neon', 'e2e.sh']" />

<Diagram name="examples-auth-1" alt="Four endpoints: bearer, api-key and basic check credentials and answer 401 when wrong, limited answers 429 after three requests" />

| Endpoint | Protection | Try |
| --- | --- | --- |
| `/api/v1/bearer` | `BearerTokenAuthorization` | `-H 'Authorization: Bearer secret-token'` |
| `/api/v1/api-key` | `HeaderApiKeyAuthentication` | `-H 'X-API-Key: secret-token'` |
| `/api/v1/basic` | `BasicAuthentication` | `-u admin:change-me` |
| `/api/v1/limited` | `NoAuthorization` and a `FixedWindowLimiter` with `NetteCacheStorage` | four calls in a minute |

## The services

<<< @/../examples/auth/config/common.neon{yaml}

`office-token` is allowed only from `10.0.0.0/8`; the test shows that a forged `X-Forwarded-For` does not help.

## The client IP

`IpDetector` takes the address from `Nette\Http\IRequest::getRemoteAddress()`, so a `Client-IP` or `X-Forwarded-For` header sent by a client changes nothing. The IP restriction of `office-token` and the rate limit counted per IP both use this address. Behind a reverse proxy or a load balancer, list it in `http: proxy:`, otherwise every client has the address of the proxy.

## HTTP Basic

`BasicAuthentication` reads the user and password from the `Authorization: Basic` header and compares them with `hash_equals()`. It gets the users from the `apiUsers` parameter and the request from the container.

## The test

<<< @/../examples/auth/e2e.sh{bash}

## FAQ

### Where do real tokens come from?

From your own `TokenRepositoryInterface` backed by a database. `StaticTokenRepository` with tokens in NEON is for examples and internal tools.

### How does the rate limit get to an endpoint?

`addApi()` gets it as the 4th argument, a `RateLimiterInterface` is not autowired. See [Rate limiting](/guide/rate-limit).

### What do the 401 messages say?

For example `Token doesn't exists or isn't active` or `Invalid IP`. See [Authorization](/guide/authorization).

### Is the handler different per endpoint?

No, `WhoAmIHandler` returns the endpoint it was called for, so the test can see which one ran.

### Can I try these in the web console?

The [OpenAPI and console example](/examples/openapi-console) has a bearer protected endpoint in the console.
