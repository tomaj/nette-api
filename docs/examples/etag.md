---
title: 'Example: ETag and conditional requests'
description: 'Runnable Nette API example with ETag, Last-Modified and Cache-Control: 304 Not Modified for GET and HEAD, 412 Precondition Failed for a stale If-Match, the api: caching: defaults and the OpenAPI document.'
---

# Example: ETag and conditional requests

`GET /api/v1/articles/detail?id=1` sends the version of the article as its `ETag`. `PUT` to the same URL changes it only when `If-Match` names that version. `GET /api/v1/articles/list` sets nothing and gets `no-store` and an automatic ETag from the neon file.

<ProjectSource name="etag" :files="['config/common.neon', 'app/Api/ArticleDetailHandler.php', 'app/Api/ArticleUpdateHandler.php', 'app/Api/ArticleListHandler.php', 'e2e.sh']" />

| Request | Response |
| --- | --- |
| `GET` detail | `200`, `ETag: "v1"`, `Last-Modified`, `Cache-Control: private, max-age=0, must-revalidate` |
| `If-None-Match: "v1"` | `304` without a body, also for `HEAD` |
| `PUT` with `If-Match: "v1"` | `200`, `ETag: "v2"` |
| `PUT` with `If-Match: "v1"` again | `412`, nothing is written |
| `GET` list | `200`, `Cache-Control: no-store`, an ETag of the body |
| `/api/v1/openapi` | the caching headers, `304` and `412` |

## Reading

<<< @/../examples/etag/app/Api/ArticleDetailHandler.php

## Writing

<<< @/../examples/etag/app/Api/ArticleUpdateHandler.php

## The list and the defaults

<<< @/../examples/etag/app/Api/ArticleListHandler.php

<<< @/../examples/etag/config/common.neon{yaml}

## The test

<<< @/../examples/etag/e2e.sh{bash}

See [Caching and conditional requests](/guide/caching).
