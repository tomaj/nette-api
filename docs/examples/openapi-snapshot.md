---
title: 'Example: OpenAPI snapshot'
description: 'Runnable Nette API example that exports its OpenAPI spec to a committed file, fails when the API changes without the snapshot, and shows the spec in a Scalar page and a Redoc page.'
---

# Example: OpenAPI snapshot

::: tip Needs 4.0.0
`api:openapi:export`, `ScalarHandler` and `RedocHandler` are new in 4.0.0.
:::

A bookshelf API with its `openapi.yaml` committed next to the code. `php bin/console api:openapi:export --check` passes while the file matches the API, and fails with a diff when a handler changes without the file. The same API serves its spec in a Scalar page at `/api/v1/docs` and a Redoc page at `/api/v1/redoc`.

<ProjectSource name="openapi-snapshot" :files="['config/common.neon', 'bin/console', 'openapi.yaml', 'e2e.sh']" />

## The config

<<< @/../examples/openapi-snapshot/config/common.neon{yaml}

`api.openapi.export` registers the command and names the snapshot. `baseUrl` is the host of `servers` in the document, because a command has no request to read it from. `ui` adds the Scalar page, the Redoc page is a plain handler endpoint. The title and description live in one neon parameter that both the command and the served `OpenApiHandler` read, so the snapshot and the served document agree.

## The command

<<< @/../examples/openapi-snapshot/bin/console{php}

## The snapshot

The committed `openapi.yaml` starts like this and goes on with the schemas and every path:

```text
openapi: 3.0.0
info:
  version: '1'
  title: 'Bookshelf API'
  description: 'Example API with a committed OpenAPI snapshot'
servers:
  -
    url: 'https://api.example.com'
```

See the [export guide](/guide/openapi-export) for the options and for a CI job, and [API docs UI](/guide/api-docs-ui) for the pages.

## The test

<<< @/../examples/openapi-snapshot/e2e.sh{bash}

## FAQ

### Why does the test change a handler?

To see the check fail. `e2e.sh` changes the summary of one endpoint, expects exit code `1` and a diff, updates the snapshot, expects `0`, and puts both files back.

### Why do the pages need the internet?

They load the viewer script from a CDN. Set `scriptUrl` to host it yourself, see [Assets](/guide/api-docs-ui#assets). The test checks the HTML only, it does not run a browser.

### Where is the second page registered?

In `endpoints:` as `RedocHandler(/api/v1/openapi, Bookshelf API)`. One `ui` section registers one page, a second viewer needs its own endpoint.
