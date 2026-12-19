---
title: Authorization
description: Protect Nette API endpoints with bearer tokens, API keys in a header, query or cookie, IP restrictions, HTTP Basic or your own ApiAuthorizationInterface.
---

# Authorization

Every endpoint has an authorization object, the third argument of `addApi()`. It implements `ApiAuthorizationInterface` with two methods: `authorized(): bool` and `getErrorMessage(): ?string`.

<Diagram name="authorization-1" alt="ApiPresenter calls authorized(); false answers 401 with getErrorMessage(), true continues to params and the handler" />

When `authorized()` returns false, the error handler answers `401` with `{"status":"error","message":"..."}` and the message from `getErrorMessage()`. Since 4.0.0 a caller that is known and not allowed gets `403` instead: [role and ACL rules](/guide/nette-security) of `nette/security` answer it, and so can [your own authorization](/guide/nette-security#_403-without-nette-security). An exception thrown from `authorized()` answers `500 Internal server error` and is logged to Tracy, or to PHP's `error_log` without `tracy/tracy`; the exception message is sent as `detail` only when error details are on. In 3.x the message itself is sent to the client.

## Built-in classes

| Class | Reads the token from | Constructor |
| --- | --- | --- |
| `NoAuthorization` | nothing, always passes | none |
| `BearerTokenAuthorization` | `Authorization: Bearer <token>` | `(TokenRepositoryInterface, IpDetectorInterface)` |
| `HeaderApiKeyAuthentication` | a header, for example `X-API-Key` | `(string $headerName, TokenRepositoryInterface, IpDetectorInterface)` |
| `QueryApiKeyAuthentication` | a query param, for example `?api_key=` | `(string $queryParamName, TokenRepositoryInterface, IpDetectorInterface)` |
| `CookieApiKeyAuthentication` | a cookie | `(string $cookieName, TokenRepositoryInterface, IpDetectorInterface)` |
| `BasicAuthentication` | the `Authorization: Basic` header (in 3.x the request URL, see below) | `(array $users, IRequest $httpRequest)` |
| `NetteUserAuthorization` (4.0.0, needs `nette/security`) | the login of `Nette\Security\User` | `(Nette\Security\User $user)` |

The token classes share `TokenAuthorization`: the token must be valid in the repository, then the client IP must pass the token's IP restriction. Since 4.0.0 they take an optional `IdentityResolverInterface` as the last argument, which says who the token belongs to; see [Roles and ACL](/guide/nette-security#who-is-the-caller).

## Tokens and IP restrictions

`TokenRepositoryInterface` has `validToken(string $token): bool` and `ipRestrictions(string $token): ?string`. `StaticTokenRepository` takes an array of token => restriction:

<<< @/../examples/auth/config/common.neon{yaml}

| Restriction | Means |
| --- | --- |
| `*` or empty string | any IP |
| `1.2.3.4` | exactly this IP |
| `1.2.3.4, 5.6.7.8` | any of the listed, separated by commas, spaces or new lines |
| `10.0.0.0/8` | an IPv4 range |
| `null` | never, `Invalid IP` |

For a real app, implement `TokenRepositoryInterface` on top of your database.

::: warning Known limits in 3.x
- **The message of an exception from `authorized()` reaches the client.** `DefaultErrorHandler` of 3.x answers `500` with the exception message, which can show database hosts or internal paths. 4.0 answers `Internal server error` and adds the message as `detail` only when error details are on.
- **IP detection can be spoofed.** The `IpDetector` of 3.x prefers the `Client-IP` and `X-Forwarded-For` headers, which any client can send. Since 4.0 it takes the address from `Nette\Http\IRequest::getRemoteAddress()`, which trusts forwarded headers only from the proxies in `http: proxy:`, so **behind a reverse proxy list it there**, otherwise every client has the address of the proxy. **A token restricted to the address of the proxy (`127.0.0.1` behind a local nginx, a range of your load balancer) then passes for every client that has the token.** See [the upgrade guide](https://github.com/tomaj/nette-api/blob/master/UPGRADE-4.0.md).
- **Only the first range counts.** In a list, checking stops at the first entry with a `/`, so `10.0.0.0/8, 192.168.0.0/16` never matches the second range. Put the range last, or one range per token.
- **BasicAuthentication reads the user from the request URL**, which `nette/http` 3.2 and newer leaves empty, so in 3.x it never passes there. Write a class that reads `$request->getBasicCredentials()`. 4.0 reads the `Authorization: Basic` header.
- **Numeric tokens never match** in `StaticTokenRepository`: PHP turns a key like `'12345'` into an integer, which is never equal to the string token. Use keys with a letter.

Since 3.6.0, `BasicAuthentication` and `StaticTokenRepository` compare passwords and tokens with `hash_equals()`, in constant time, so the response time does not reveal how much of a token was right. Which values match is the same as before. In your own [token repository](#your-own-authorization) or authorization, compare secrets with `hash_equals()` too.
:::

### Custom error message

`validToken()` can throw `InvalidTokenException` instead of returning `false`. Its message becomes the `message` in the 401 response, so you can tell the client why the token was refused, for example which permission is missing:

```php
use Tomaj\NetteApi\Exception\InvalidTokenException;

public function validToken(string $token): bool
{
    $apiToken = $this->tokens->findActive($token);
    if ($apiToken === null) {
        return false; // default message: Token doesn't exists or isn't active
    }
    if (!$apiToken->hasPermission('articles.write')) {
        throw new InvalidTokenException('Token is missing permission "articles.write"');
    }
    return true;
}
```

::: warning
The message is sent to the client as is. Don't put anything sensitive in it.
:::

## Your own authorization

```php
<?php

declare(strict_types=1);

namespace App\Api;

use Nette\Security\User;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;

final class AdminOnlyAuthorization implements ApiAuthorizationInterface
{
    public function __construct(private User $user) {}

    public function authorized(): bool
    {
        return $this->user->isInRole('admin');
    }

    public function getErrorMessage(): ?string
    {
        return 'Admins only';
    }
}
```

::: tip Roles of Nette Security
For the roles and permissions your application has in `nette/security` you do not need a class like this one. Since 4.0.0 write `#[Authorize(role: 'admin')]` on the handler, see [Roles and ACL](/guide/nette-security).
:::

For a rate limit with `key: identity`, implement `AuthorizationIdentityInterface` too: `getIdentity()` returns who called (a user id, a token), or `null` before a successful `authorized()`. The built-in token authorizations return the token and `BasicAuthentication` the user name. A subclass that overrides their `authorized()` without calling the parent must override `getIdentity()` too. See [Rate limiting](/guide/rate-limit#before-and-after-authorization).

## FAQ

### What does the 401 body look like?

`{"status":"error","message":"Token doesn't exists or isn't active"}`, or another message from `getErrorMessage()`. You can change it in your own [error handler](/guide/errors).

### How do I let in only some roles?

With `#[Authorize(role: 'admin')]` or `#[Authorize(resource: 'article', privilege: 'edit')]` on the handler, checked against the roles and the ACL of `nette/security`. A caller without the role gets `403`. See [Roles and ACL](/guide/nette-security).

### Can one endpoint accept a bearer token or an API key?

Write a class that tries both: call `authorized()` on each and remember which message to return. The [authorization example](/examples/auth) shows each method on its own endpoint.

### Does the console send my token?

Yes, the [web console](/guide/console) has a field for the bearer token, for header, query and cookie API keys, and user and password for Basic.

### How do I tell OpenAPI that an endpoint needs a token?

`OpenApiHandler` reads the authorization class and adds the matching security scheme. See [OpenAPI](/guide/openapi).

### Where do I limit how often a token may call the API?

That is a [rate limit](/guide/rate-limit), set per endpoint next to the authorization.
