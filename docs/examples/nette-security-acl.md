---
title: 'Example: Nette Security roles and ACL'
description: 'Runnable Nette API example: endpoints limited by the roles and the ACL of nette/security with the Authorize attribute and the authorize key, an identity from a bearer token, 401 and 403, and the rules in OpenAPI.'
---

# Example: Nette Security roles and ACL

A newsroom API whose endpoints ask the [roles and the ACL](/guide/nette-security) the application already has in `nette/security`.

<ProjectSource name="nette-security-acl" :files="['config/common.neon', 'app/Security/AclFactory.php', 'app/Security/ApiUsers.php', 'app/Api/ArticlePublishHandler.php', 'e2e.sh']" />

::: tip Since 4.0.0
Roles and ACL on endpoints are new in 4.0.0, which is not released yet, so `composer install` cannot resolve it yet. Run it against a checkout of `master` with `examples/ci/example.sh nette-security-acl` from the repository root.
:::

| Token | User | Roles |
| --- | --- | --- |
| `reader-token` | Rudo | `reader` |
| `editor-token` | Emil | `editor` |
| `chief-token` | Clara | `editor`, `chief` |
| `admin-token` | Anna | `admin` |
| `printer-token` | nobody, a machine | |

| Endpoint | Rule | Lets in |
| --- | --- | --- |
| `GET /api/v1/reports` | `#[Authorize(role: 'admin')]` | Anna |
| `GET /api/v1/articles` | `#[Authorize(resource: 'article', privilege: 'view')]` | every user |
| `POST /api/v1/articles/edit` | `#[Authorize(resource: 'article', privilege: 'edit')]` | Emil, Clara, Anna |
| `POST /api/v1/articles/publish` | `#[Authorize(role: 'editor')]` and `#[Authorize(resource: 'article', privilege: 'publish')]` | Clara |
| `DELETE /api/v1/articles` | `authorize: {resource: article, privilege: delete}` in neon | Clara, Anna |
| `GET /api/v1/me` | none, only the token | every token |

A request without a token, or with an unknown one, answers `401`. A user the rule refuses gets `403 {"status":"error","message":"Access denied"}`. The example sets `errors: {format: negotiating}`, so a client that sends `Accept: application/problem+json` gets both as [problem details](/guide/problem-details).

## The configuration

<<< @/../examples/nette-security-acl/config/common.neon{yaml}

## The roles and permissions

<<< @/../examples/nette-security-acl/app/Security/AclFactory.php

## From a token to an identity

<<< @/../examples/nette-security-acl/app/Security/ApiUsers.php

## Two rules on one handler

<<< @/../examples/nette-security-acl/app/Api/ArticlePublishHandler.php

Emil has the role and the ACL does not let an editor publish. Anna may publish by the ACL and has no role `editor`. Only Clara passes both.

## The identity in a handler

<<< @/../examples/nette-security-acl/app/Api/MeHandler.php

## The test

<<< @/../examples/nette-security-acl/e2e.sh{bash}

## FAQ

### Why does `printer-token` get 401 on the articles and 200 on `/me`?

The token is valid and belongs to nobody. `/me` has no rules, so the token is enough. The articles have a rule, and a rule needs an identity.

### Where would real users come from?

From your database: `ApiUsers` would look the token up and return a `SimpleIdentity` with the id and the roles of its user, the same identity your authenticator returns at login.

### Does the application need the `security:` section of Nette?

No. The example registers a `Permission` as a service. An authorizator from the `security: roles:` and `resources:` sections of `nette/security` works the same, it is a `Nette\Security\Authorizator` service too.
