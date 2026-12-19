---
title: Roles and ACL (Nette Security)
description: Limit Nette API endpoints with the roles and the ACL your application already has in nette/security, with the Authorize attribute or the authorize key, an identity from a token or from the logged-in user, 401 for nobody and 403 for a caller that is not allowed.
---

# Roles and ACL (Nette Security)

An application that uses `nette/security` already has its roles and its permissions. Endpoints can ask the same ones, so there is no second list of who may do what ([#208](https://github.com/tomaj/nette-api/issues/208)).

::: tip Since 4.0.0
Everything on this page is new in 4.0.0. It needs the `nette/security` package: `composer require nette/security`. The package stays optional, an API without roles works without it.
:::

```php
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Attribute\Post;

#[Post(1, 'articles', 'publish')]
#[Authorize(role: 'editor')]
#[Authorize(resource: 'article', privilege: 'publish')]
final class ArticlePublishHandler extends BaseHandler
{
}
```

The [authorization](/guide/authorization) of the endpoint says who is calling. The rules then say whether that caller may. The [Nette Security example](/examples/nette-security-acl) is a whole application with it.

## 401 or 403

| The caller | Answer | Message |
| --- | --- | --- |
| sent no credentials, or wrong ones | `401` | the message of the authorization, for example `Token doesn't exists or isn't active` |
| has valid credentials that belong to no identity | `401` | `Caller identity is not known` |
| is known and a rule refuses it | `403` | `Access denied` |
| is known and passes every rule | the handler runs | |

`401` means "tell me who you are", `403` means "I know who you are, and you may not". A client that gets `403` gains nothing by sending the same credentials again.

The authorization of an endpoint with rules can be an `AclAuthorization` of your own. The extension wraps it in another one: the caller must pass the rules of both, and a rule of either that refuses a known caller answers `403`.

## The rules

| Rule | The caller passes when |
| --- | --- |
| `#[Authorize(role: 'admin')]` | its identity has the role `admin` |
| `#[Authorize(resource: 'article', privilege: 'edit')]` | the ACL allows `edit` on `article` to one of its roles |
| `#[Authorize(resource: 'article')]` | the ACL allows every privilege of `article` to one of its roles |
| `#[Authorize(role: 'editor', resource: 'article')]` | both hold |

The attribute is repeatable and every rule must pass. Rules on a parent class apply to the handlers that extend it. The attribute belongs on the class; on a method the container does not compile and the error names the method.

A role rule asks for the role itself, the way `Nette\Security\User::isInRole()` does. When `chief` inherits from `editor` in your `Permission`, an identity with only `chief` does not pass `role: 'editor'`, and it passes every resource rule that `editor` passes. Prefer resource rules where roles inherit.

A resource rule calls `Nette\Security\Authorizator::isAllowed($role, $resource, $privilege)` for each role of the identity, and one role that is allowed is enough. An identity without roles passes no rule.

A privilege without a resource, an empty name or a rule with neither a role nor a resource stops the container at compile time.

## Set it up

<<< @/../examples/nette-security-acl/config/common.neon{yaml}

Three things are needed:

1. **An authorizator** for the rules with a resource: the only `Nette\Security\Authorizator` service of the container is used, usually a `Nette\Security\Permission`. With several of them, or to use another one, name it in `api: security: authorizator:`. Rules with only a role need none.
2. **An authorization that knows the identity**, see below.
3. **The rules**, as `#[Authorize]` on the handler or as the `authorize` key of the endpoint in neon.

### Rules in neon

```neon
api:
	endpoints:
		- {method: DELETE, version: 1, package: articles, handler: App\Api\ArticleDeleteHandler, authorize: {resource: article, privilege: delete}}
		- {method: GET, version: 1, package: reports, handler: App\Api\ReportHandler, authorize: [{role: admin}, {resource: report}]}
```

`authorize` takes one rule or a list of rules with the keys `role`, `resource` and `privilege`. The rules of neon and the attributes of the handler class add up, all of them must pass.

## Who is the caller

The rules need a `Nette\Security\IIdentity` with roles. An authorization that can give one implements `IdentityAuthorizationInterface`. Three ways to get it:

### A token that belongs to a user

The token authorizations (`BearerTokenAuthorization` and the API keys in a header, query or cookie) ask an `IdentityResolverInterface` who the accepted token belongs to:

<<< @/../examples/nette-security-acl/app/Security/ApiUsers.php

Register it as `api: security: identityResolver:` and every token authorization of the container gets it. The resolver is asked only after the token and the IP restriction passed. Returning `null` means the token is fine and belongs to nobody: an endpoint without rules lets it in, an endpoint with rules answers `401`. Without a resolver every token belongs to nobody, so rules on a token endpoint answer `401` until you register one.

By hand the resolver is the last constructor argument: `new BearerTokenAuthorization($tokens, $ipDetector, $resolver)`.

### The user logged in to the application

`NetteUserAuthorization` lets in the user that is logged in to `Nette\Security\User`, for an API called by the pages of the same application:

```neon
api:
	authorizations:
		session: Tomaj\NetteApi\Authorization\NetteUserAuthorization
	defaults:
		authorization: session
```

It only reads the login state. It logs nobody in or out, and a request without a login answers `401 User is not logged in`.

The browser sends the session cookie with requests from other websites too, so restrict such endpoints to JSON with `#[Consumes('application/json')]` and keep `SameSite` on the cookie, as [Forms and cookie-authenticated endpoints](/guide/typed-input-body#forms-and-cookie-authenticated-endpoints) explains.

### Your own authorization

Implement `IdentityAuthorizationInterface`: `authorized()`, `getErrorMessage()`, `getIdentity()` with a string for the [rate limit](/guide/rate-limit), and `getSecurityIdentity()` with the `IIdentity`, or `null` before a successful `authorized()`.

`BasicAuthentication` and `NoAuthorization` know no identity. Rules on an endpoint with one of them stop the container at compile time, and the error says which authorization to use.

## The identity in the handler

A handler that extends `BaseHandler` reads the identity of the request with `getSecurityIdentity()`. Use it for what a rule cannot say, for example that an editor may change only their own article:

```php
public function handle(array $params): ResponseInterface
{
    $identity = $this->getSecurityIdentity();
    $article = $this->articles->get($params['id']);
    if ($article->authorId !== $identity?->getId()) {
        return new JsonApiResponse(403, ['status' => 'error', 'message' => 'This is not your article']);
    }
    // ...
}
```

It is the identity of the authorization of the endpoint, also on an endpoint without rules, and `null` when the authorization knows none. A handler that takes the PSR-7 request ([`PsrHandlerInterface`](/guide/middlewares#a-handler-with-the-psr-7-request)) reads the same object from the `RequestAttributes::SECURITY_IDENTITY` request attribute.

## The 403 answer

The error handler builds it in `handleForbidden()`:

| Error handler | Answer |
| --- | --- |
| `DefaultErrorHandler` | `403 {"status":"error","message":"Access denied"}` |
| `ProblemDetailsErrorHandler` | `403` `application/problem+json` with the `type` slug `forbidden`, the title `Forbidden` and the message as `detail` |

::: warning Breaking change in 4.0.0
`ErrorHandlerInterface` has the new method `handleForbidden(ApiAuthorizationInterface $auth, array $params): ResponseInterface`. Your own error handler must add it, see the [upgrade guide](/upgrade-4.0). A handler that wraps another one delegates it like the other methods.
:::

The answer does not say which rule refused the caller. Your error handler can read it: `$auth` is the `AclAuthorization`, and `getDeniedRule()` returns the rule, also a rule of an `AclAuthorization` inside it.

## OpenAPI

An endpoint with rules gets, next to `401`, a `403` response, and its rules as the `x-acl` extension of the operation. The security scheme stays the one of its authorization, for example `Bearer`:

```json
{
  "security": [{"Bearer": []}],
  "x-acl": [{"role": "editor"}, {"resource": "article", "privilege": "publish"}],
  "responses": {"401": {}, "403": {}}
}
```

See [OpenAPI](/guide/openapi).

## 403 without Nette Security

An authorization of your own can answer `403` too, with no `nette/security`: implement `AuthorizationForbiddenInterface` and return `true` from `isForbidden()` when the last `authorized()` refused a caller that it knows. The error handler then answers with `handleForbidden()` and OpenAPI lists `403`. On an endpoint with rules, the `AclAuthorization` around it answers `403` for such a caller too.

## Endpoints registered by hand

Without the [DI extension](/guide/di-extension), wrap the authorization yourself:

```php
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;

$apiDecider->addApi(
    new EndpointIdentifier('POST', 1, 'articles', 'publish'),
    $publishHandler,
    new AclAuthorization($bearer, [new Authorize(resource: 'article', privilege: 'publish')], $authorizator),
);
```

`addApi()` does not read attributes. To keep a forgotten wrap from opening an endpoint, a handler class with `#[Authorize]` whose authorization is not an `AclAuthorization` answers `500` and never runs.

## FAQ

### Do I have to install nette/security?

Only for the rules, `NetteUserAuthorization` and the identity resolver. Without the package the rest of the library works as before; `api: security:` or a rule then stops the container with a message that says to run `composer require nette/security`.

### Why does my chief editor get 403 on `role: 'editor'`?

A role rule asks for the role itself, role inheritance belongs to the ACL. Give the identity both roles, or use a resource rule.

### Why does a valid token get 401 and not 403?

The token belongs to no identity: no identity resolver is registered, or it returned `null`. Without an identity nobody is known, so the answer is `401 Caller identity is not known`.

### Can a rule look at the record, like "only the author"?

No, a rule knows the caller and not the record. Check it in the handler with `getSecurityIdentity()`.

### Does the rate limit still see the caller?

Yes, `key: identity` gets the same string as without rules: the token, or the id of the logged-in user.

### Does it log the user in to `Nette\Security\User`?

No. The identity lives for the request, in the handler and in the request attribute. `$user->isLoggedIn()` in a service stays what the session says.
