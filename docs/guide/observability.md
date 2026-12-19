---
title: Request IDs, metrics and tracing
description: Follow an API request across logs, metrics and traces. Nette API accepts or generates a request ID, returns it in a header and passes it to the logger, Problem Details and the Tracy log, records Prometheus metrics and sends OpenTelemetry spans.
---

# Request IDs, metrics and tracing

A request ID ties together the log line, the error body, the metrics and the trace of one request. Metrics and traces are optional: each needs a package that Nette API only suggests, and does nothing without it.

::: tip Since 4.0.0
New in 4.0.0. The request ID is always on. `ApiLoggerInterface::log()` got a last argument for it, so [your own logger must accept it](https://github.com/tomaj/nette-api/blob/master/UPGRADE-4.0.md#request-id-for-the-logger).
:::

## The request ID

Every request gets an ID, in this order:

1. a valid `X-Request-Id` header of the request;
2. the trace ID of a valid [`traceparent`](https://www.w3.org/TR/trace-context/) header;
3. a generated UUIDv7, such as `019b76da-a87b-7c3e-9a51-3f0c2d7e8b14`.

A valid `X-Request-Id` has 1 to 128 characters from `A-Z a-z 0-9 . _ : = -`. Anything else, such as spaces, new lines or a longer value, is ignored, and the ID comes from the next rule. A `traceparent` is valid only in the W3C form: four fields, a version that is not `ff`, a 32 digit trace ID and a 16 digit parent ID in lowercase hex, neither all zeros.

The ID goes to:

| Where | How |
| --- | --- |
| the response | the `X-Request-Id` header, on every response including `401`, `404`, `429` and errors |
| the logger | the last argument of `ApiLoggerInterface::log()`, see [Logging](/guide/logging) |
| Problem Details | the `requestId` member, see [Problem Details](/guide/problem-details) |
| the Tracy log | a `[request ID]` prefix on every line that Nette API writes; an exception also gets a line with the ID and the name of its file when Tracy's own file logger is in use, a custom Tracy logger gets the exception once, see [Debugging with Tracy](/guide/tracy-panel) |
| the Tracy panel | a `Request ID` row in the request section |
| the span | the `nette_api.request_id` attribute |

A client that sends no ID sees the generated one in the response and can quote it to support.

```yaml
api:
	observability:
		requestId:
			header: X-Correlation-Id   # the default is X-Request-Id
```

## Metrics

`MetricsCollectorInterface` gets one `RequestMetrics` for every request: the method, the route, the status, the duration, the request ID and the duration of each step. The route is the URL of the endpoint, such as `v1/users/{id}`, never the real path, so a label has a small number of values. A request that matched no endpoint has the route `unmatched`.

The steps are `deprecation`, `rate_limit` (before and after the authorization), `params`, `authorization`, `idempotency`, `conditional_request`, `handler` and `output`. A step that never ran is not recorded.

For tests there is `InMemoryMetricsCollector`, which keeps the records in `$records`. Your own collector implements `record()`; an exception in it is logged and never changes the response.

### Prometheus

Install [promphp/prometheus_client_php](https://github.com/PromPHP/prometheus_client_php) and give the adapter a `CollectorRegistry`. PHP forgets everything after a request, so use a storage that all requests share: Redis, APCu or a database.

```yaml
api:
	authorizations:
		scrape: Tomaj\NetteApi\Authorization\BearerTokenAuthorization(...)

	observability:
		metrics:
			collector: prometheus
			registry: @prometheusRegistry
			namespace: shop            # the default is nette_api
			endpoint:                  # optional
				authorization: scrape
```

| Metric | Type | Labels |
| --- | --- | --- |
| `shop_http_requests_total` | counter | `method`, `route`, `status` |
| `shop_http_request_duration_seconds` | histogram | `method`, `route` |
| `shop_http_request_step_duration_seconds` | histogram | `step` |

With `endpoint`, the extension adds `GET /api/v1/metrics` for the Prometheus scraper. It has no default access: `authorization` is required, a service name from `api: authorizations` or a `@service`. The endpoint is not rate limited. `version`, `package` and `action` change its URL. Without `endpoint` you render the registry yourself.

### Your own collector

```yaml
services:
	metricsCollector: App\StatsdMetricsCollector

api:
	observability:
		metrics:
			collector: @metricsCollector
```

`registry` and `namespace` belong to the Prometheus adapter: with another collector they are an error.

## Tracing

Install [open-telemetry/api](https://packagist.org/packages/open-telemetry/api), and the SDK or an exporter of your choice. The adapter makes one `SERVER` span for the request, named `HTTP GET v1/users/{id}`, and a child span for each step. A `traceparent` header of the request is the parent, so the trace continues from the caller. The span has `http.request.method`, `url.path`, `http.route`, `http.response.status_code` and `nette_api.request_id`. A response with a status of 500 or more marks the span as an error and records the exception.

```yaml
services:
	tracerProvider: App\Services::tracerProvider()

api:
	observability:
		tracing:
			tracer: opentelemetry
			provider: @tracerProvider   # optional, the global provider is the default
```

Spans of your handler, for example from a database client, are children of the request span, because the adapter makes it the active span.

An own tracer implements `RequestTracerInterface`, whose `start()` returns a `RequestSpanInterface`.

## Without the packages

Nette API loads nothing of Prometheus or OpenTelemetry until you configure it. With `collector: prometheus` or `tracer: opentelemetry` and the package missing, the container fails to compile and says which `composer require` to run. The request ID, `MetricsCollectorInterface` and your own collector need no package.

## Failures

A collector or tracer that throws never changes the response. The exception goes to the Tracy log, or to `error_log` without Tracy, and the request goes on.

## Example

[examples/observability](/examples/observability) runs all of it, and CI calls it.
