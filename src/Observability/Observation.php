<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability;

use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Handlers\DefaultHandler;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Misc\SafeLog;

/**
 * What the metrics collector and the tracer learn about one request. The adapters are third-party code or a client of a
 * remote service, so an exception of theirs is only logged: the response of the API is already made.
 *
 * @internal
 */
final class Observation
{
    private const float NANOSECONDS_PER_SECOND = 1e9;

    private readonly string $method;

    private string $route = RequestMetrics::UNMATCHED;

    /** @var array<string, float> */
    private array $steps = [];

    private ?string $running = null;

    private int $stepStarted = 0;

    private ?Throwable $error = null;

    private readonly int $started;

    public function __construct(
        ServerRequestInterface $request,
        private readonly string $requestId,
        private readonly ?MetricsCollectorInterface $metrics,
        private readonly ?RequestSpanInterface $span,
    ) {
        $this->method = RequestMetrics::method($request->getMethod());
        $this->started = hrtime(true);
    }

    public static function of(ServerRequestInterface $request): ?self
    {
        $observation = $request->getAttribute(RequestAttributes::OBSERVATION);
        return $observation instanceof self ? $observation : null;
    }

    public function route(Api $api): void
    {
        if ($api->getHandler() instanceof DefaultHandler) {
            return;
        }

        $this->route = rtrim($api->getEndpoint()->getUrl(), '/');
        $this->guard(fn () => $this->span?->route($this->method, $this->route));
    }

    /**
     * @param non-empty-string $name
     */
    public function startStep(string $name): void
    {
        $this->endStep($this->running);
        $this->running = $name;
        $this->stepStarted = hrtime(true);
        $this->guard(fn () => $this->span?->startStep($name));
    }

    /**
     * Ends the running step; does nothing when $name is not the running one, so a step that ended early is not ended twice
     */
    public function endStep(?string $name): void
    {
        if ($name === null || $name !== $this->running) {
            return;
        }

        $this->running = null;
        $this->steps[$name] = ($this->steps[$name] ?? 0.0) + (hrtime(true) - $this->stepStarted) / self::NANOSECONDS_PER_SECOND;
        $this->guard(fn () => $this->span?->endStep($name));
    }

    public function failed(Throwable $error): void
    {
        $this->error = $error;
    }

    public function finish(int $status): void
    {
        $this->endStep($this->running);
        $duration = (hrtime(true) - $this->started) / self::NANOSECONDS_PER_SECOND;
        $this->guard(fn () => $this->span?->end($status, $this->error));
        $this->guard(fn () => $this->metrics?->record(new RequestMetrics($this->method, $this->route, $status, $duration, $this->requestId, $this->steps)));
    }

    /**
     * @param \Closure(): mixed $call
     */
    private function guard(\Closure $call): void
    {
        try {
            $call();
        } catch (Throwable $throwable) {
            SafeLog::write($throwable, SafeLog::EXCEPTION, context: 'The metrics or the trace of the request failed: ');
        }
    }
}
