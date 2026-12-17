---
title: Contributte integration
description: How Nette API works next to contributte/middlewares, which runs a middleware chain around Nette Application, and how to reuse a double-pass Contributte middleware as a PSR-15 middleware of the API.
---

# Contributte integration

[contributte/middlewares](https://github.com/contributte/middlewares) wraps a Nette application in a chain of middlewares. Nette API has its own [PSR-15 pipeline](/guide/middlewares) inside `ApiPresenter`. The two work together, as two layers.

::: warning Contributte middlewares are not PSR-15
`contributte/middlewares` 0.x defines `IMiddleware` with `__invoke($request, $response, $next)`, the older double-pass style. That is not `Psr\Http\Server\MiddlewareInterface`, so you cannot list one directly under `api: middlewares`. Use the adapter below, or put the middleware in the Contributte chain around the whole application.
:::

## The API behind a Contributte chain

Use the Nette mode of `contributte/middlewares`: its `PresenterMiddleware` runs the Nette application at the end of the chain, so routing finds `ApiPresenter` as usual and nothing in the API changes:

```neon
extensions:
	middleware: Contributte\Middlewares\DI\NetteMiddlewaresExtension

middleware:
	middlewares:
		- Contributte\Middlewares\TracyMiddleware
		- Contributte\Middlewares\PresenterMiddleware
```

What runs in the Contributte chain applies to the whole application, the website and the API. What you list in `api: middlewares` applies only to the API, after the endpoint is known, and can read the endpoint, the handler and later the params and the identity from the request attributes. Prefer the first for things that do not depend on the endpoint, for example HTTPS enforcement, and the second for the rest.

## A Contributte middleware inside the API

An adapter of a few lines turns a double-pass middleware into a PSR-15 one. It is your code, not part of the library:

```php
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class DoublePassAdapter implements MiddlewareInterface
{
	public function __construct(private object $middleware) {}

	public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
	{
		return ($this->middleware)(
			$request,
			new Response(),
			static fn (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface => $handler->handle($request),
		);
	}
}
```

```neon
api:
	middlewares:
		- App\Api\Middleware\DoublePassAdapter(Contributte\Middlewares\EnforceHttpsMiddleware())
```

`EnforceHttpsMiddleware` answers a request over plain HTTP with `400` and passes an HTTPS request on. Choose a middleware that does not change the route or the method: the endpoint is looked up before your middlewares run, so a method override would come too late.

The empty response passed as the second argument is only a placeholder for middlewares that write to it, the answer of the API comes from the next step. A middleware that needs the real response before the API ran will not work this way.

## Apitte

Apitte is a separate API framework built on `contributte/middlewares`. Nette API does not use it and does not need it. If you move from Apitte, the middlewares you wrote as PSR-15 middlewares can be used here unchanged.

## FAQ

### Do I need contributte/middlewares to use middlewares in Nette API?

No. The pipeline of `ApiPresenter` is PSR-15 on its own, the package is only an option for the part of the application outside the API.

### Why is there no Contributte adapter in the library?

The double-pass interface of 0.x is not a standard, and its response argument has no meaning in a PSR-15 pipeline. An adapter in your project can choose what to do with it.
