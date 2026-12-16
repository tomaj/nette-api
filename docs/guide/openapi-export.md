---
title: OpenAPI export and CI check
description: 'Write the OpenAPI spec of your Nette API to a file with the api:openapi:export command, commit it, and fail the CI build when the API changes without the snapshot.'
---

# OpenAPI export and CI check

::: tip Since 4.0.0
The `api:openapi:export` command and the `api.openapi` keys of the DI extension are new in 4.0.0.
:::

The OpenAPI document is the contract of your API, but nothing tells you when a code change alters it. `api:openapi:export` writes the same document that [`OpenApiHandler`](/guide/openapi) serves to a file. Commit that file, and a pull request that changes the API shows the change as a diff. With `--check` the command compares the current document with the committed file and exits with `1` and a diff when they differ, so CI fails until someone updates the snapshot on purpose.

The command needs `symfony/console`, which Nette API only suggests:

```bash
composer require symfony/console
composer require symfony/yaml   # only for --format=yaml
```

## Register the command

Set `api.openapi.export` in the [DI extension](/guide/di-extension). That registers the command as the service `api.openapi.command`, tagged `console.command` so Symfony Console bridges such as Contributte Console find it.

```yaml
api:
	openapi:
		export: %rootDir%/openapi.yaml
		baseUrl: https://api.example.com
		version: 1
		initData:
			info:
				title: Bookshelf API
```

With a plain Symfony `Application` add the service yourself, as [the example](/examples/openapi-snapshot) does in `bin/console`:

<<< @/../examples/openapi-snapshot/bin/console{php}

Without the extension build the command from its parts: `new OpenApiExportCommand(new OpenApiExporter($apiDecider, $apiLink, baseUrl: 'https://api.example.com', version: '1'))`. The `ApiLink` needs a `LinkGenerator` whose reference URL has your host, because there is no HTTP request in a console. The extension builds it from the router and `baseUrl`.

## Write the spec

```bash
php bin/console api:openapi:export                    # to the file api.openapi.export, or to stdout without it
php bin/console api:openapi:export --output=openapi.json
php bin/console api:openapi:export --format=yaml --output=-   # to stdout
```

| Option | Meaning |
| --- | --- |
| `--format`, `-f` | `json` or `yaml`. Default: the extension of the output file, then `api.openapi.format`, then `json`. `yaml` needs `symfony/yaml`. |
| `--output`, `-o` | The file to write, `-` for stdout. Default: `api.openapi.export`, and stdout when it is not set. Missing folders are created. |
| `--check[=FILE]` | Write nothing. Compare the spec with `FILE`, by default with `--output` or `api.openapi.export`. |
| `--api-version` | The version of the endpoints to export. Needed only when the API has more than one version and `api.openapi.version` is not set. |

The output is the same for the same endpoints: JSON with four-space indent and a final newline, YAML as `OpenApiHandler?format=yaml` writes it. Two runs give identical files, so the diff shows only real changes.

The document has `servers[0].url` from `api.openapi.baseUrl` (`http://localhost` when it is not set). Set it to the address of the API, or the clients you [generate](/guide/client-generation) from the snapshot point to localhost.

## Check the snapshot in CI

```bash
php bin/console api:openapi:export --check
```

| Exit code | Meaning |
| --- | --- |
| `0` | The file is up to date. |
| `1` | The spec differs from the file (a unified diff is printed) or the file does not exist. |
| `2` | Wrong usage: no file to check, an unknown format, a version that is not clear. |

The output when a summary changed:

```diff
--- openapi.yaml
+++ the current spec
@@ -58,7 +58,7 @@
 paths:
   /api/v1/books:
     get:
-      summary: 'List books'
+      summary: 'List all books'
       description: 'Returns books published in the given year or later.'
       tags:
         - books
The OpenAPI spec differs from openapi.yaml. If the change is intended, update the snapshot with: api:openapi:export --output=openapi.yaml
```

The check reads line ends of the file as `\n`, so a snapshot checked out with `core.autocrlf` on Windows still matches.

A GitHub Actions job:

```text
name: OpenAPI snapshot
on: pull_request

jobs:
  openapi:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
      - run: composer install --no-interaction --no-progress
      - run: php bin/console api:openapi:export --check
```

A developer who changes the API runs `php bin/console api:openapi:export` and commits the new file with the code. The reviewer sees both.

### Breaking changes

A diff shows every change, not which ones break clients. Compare the snapshot of the pull request with the one on the main branch with [oasdiff](https://github.com/oasdiff/oasdiff):

```bash
git fetch --depth=1 origin master   # a CI checkout has only the commit of the pull request
git show origin/master:openapi.yaml > /tmp/base.yaml
oasdiff breaking /tmp/base.yaml openapi.yaml --fail-on ERR
```

## Configuration

| Key | Default | Meaning |
| --- | --- | --- |
| `api.openapi.export` | `null` | The snapshot file. The command is registered only when it is set. |
| `api.openapi.format` | `null` | `json` or `yaml` for a file without a known extension and for stdout. |
| `api.openapi.version` | `null` | The version to export. `null` is the only version of the API. |
| `api.openapi.baseUrl` | `http://localhost` | The URL the API is served from, the base of `servers` in the document. Add the path of the application when the API is in a subdirectory, such as `https://example.com/app`. |
| `api.openapi.initData` | `[]` | A map merged into the document, the `initData` of `OpenApiHandler`. |
| `api.openapi.allowedEndpoints` | `[]` | The `allowedEndpoints` of `OpenApiHandler`. |
| `api.openapi.specBuilder` | `null` | A service implementing `SpecBuilderInterface`, as in [OpenAPI](/guide/openapi#builders). |

`initData` and `allowedEndpoints` are used by the command only. If you also register `OpenApiHandler` as an endpoint, give it the same values, for example from one neon parameter as [the example](/examples/openapi-snapshot) does, so the served document and the snapshot agree.

## FAQ

### Why does `--check` fail on a machine where it passes on mine?

The document depends on the code and on the config, not on the machine. Common causes: a different `baseUrl`, different environment variables read by `initData`, a `composer install` of other dependency versions, or a snapshot written with another `--format`.

### Does the command call my endpoints?

No. It reads the params, outputs and authorization of the handlers, as `OpenApiHandler` does.

### Can I export one version of an API with several versions?

Yes: `--api-version=2` or `api.openapi.version: 2`. Run the command once per version, each with its own `--output`.

### Why is there no `--check FILE` with a space?

There is: `--check openapi.yaml` works, because the value is optional. A `--check` followed by another option, such as `--check --output=openapi.yaml`, uses that option's file.
